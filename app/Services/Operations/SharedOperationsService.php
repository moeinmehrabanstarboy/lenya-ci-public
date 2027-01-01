<?php

namespace App\Services\Operations;

use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\ResolveFinancialExchangeRate;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Manufacturing\ManufacturingCostingLedgerService;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Workspaces\AutomaticBusinessResourceCodeGenerator;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Operations\Decimal;
use App\Support\Operations\MeasurementUnitCatalog;
use App\Support\Operations\WeightMeasurement;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SharedOperationsService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordFinancialTransaction $financialTransactions,
        private readonly FinancialDocumentService $financialDocuments,
        private readonly EntitlementService $entitlements,
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly ManufacturingCostingLedgerService $manufacturingCostingLedger,
        private readonly AutomaticBusinessResourceCodeGenerator $resourceCodes,
        private readonly ProductBarcodeRegistrySynchronizer $productBarcodeRegistry,
    ) {}

    private function context(
        int $workspaceId,
        User $actor,
        bool $write = true,
        array $requiredBranchIds = [],
        bool $allowInactiveOrganizationWrite = false,
        bool $allowManufacturingPermission = false,
        bool $allowRestaurantPermission = false,
        array $requiredProfileModules = ['operations', 'inventory'],
    ): array {
        $tenant = $this->currentTenant->require();
        $workspaceQuery = Workspace::query()->where('tenant_id', $tenant->id)->whereKey($workspaceId);
        if ($write) {
            $workspaceQuery->lockForUpdate();
        }
        $workspace = $workspaceQuery->firstOrFail();
        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);
        $this->profileAccess->assertSupportsAnyModule($workspace, $requiredProfileModules);
        $tenantMembership = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists()
            && DB::table('tenant_user')
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $actor->id)
                ->where('status', 'active')
                ->exists();

        $membership = $tenantMembership
            ? DB::table('workspace_user')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('user_id', $actor->id)
                ->where('status', 'active')->first()
            : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace لازم است.');
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['status', 'business_type']);

        if (! $organization) {
            abort(404);
        }

        if ($write && $organization->status !== 'active' && ! $allowInactiveOrganizationWrite) {
            throw new AuthorizationException('عملیات جدید در سازمان غیرفعال مجاز نیست.');
        }

        $workspaceProfile = $this->profileAccess->profile($workspace);
        $modulePermission = ($workspaceProfile['family'] ?? null) === 'contracting'
            ? 'projects'
            : (in_array($organization->business_type, ['retail', 'store', 'shop', 'market'], true)
                ? 'store'
                : 'operations');
        $requiredPermission = $modulePermission.'.'.($write ? 'manage' : 'view');

        $hasOperationsPermission = $this->permissions->allows($membership->role, $requiredPermission, (int) $workspace->getKey());
        $hasManufacturingPermission = $write && $allowManufacturingPermission
            && $this->permissions->allows($membership->role, 'manufacturing.manage', (int) $workspace->getKey());
        $hasRestaurantPermission = $write && $allowRestaurantPermission
            && in_array($organization->business_type, ['restaurant', 'cafe'], true)
            && $this->permissions->allows($membership->role, 'restaurant.manage', (int) $workspace->getKey());

        if (! $hasOperationsPermission && ! $hasManufacturingPermission && ! $hasRestaurantPermission) {
            $canManageRequiredBranches = $write && $requiredBranchIds !== []
                && $this->canManageRequiredBranches((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), array_map('intval', $requiredBranchIds));
            if (! $canManageRequiredBranches) {
                throw new AuthorizationException($write ? 'مجوز مدیریت عملیات این فضای کاری یا همه شعب انتخاب‌شده را ندارید.' : 'مجوز مشاهده عملیات این فضای کاری را ندارید.');
            }
        }

        if ($hasManufacturingPermission && $requiredBranchIds !== []
            && ! $this->canManageRequiredBranches((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), array_map('intval', $requiredBranchIds))) {
            throw new AuthorizationException('به همه شعب انتخاب‌شده برای عملیات تولید دسترسی ندارید.');
        }

        if ($write) {
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        }

        return [$tenant, $workspace];
    }

    /**
     * Resolve party-directory access through the workspace's actual activity.
     * Contracting uses the existing Projects module entitlement and permissions;
     * commercial and industrial profiles keep their current shared-operation path.
     *
     * @return array{0: Tenant, 1: Workspace}
     */
    private function partyContext(int $workspaceId, User $actor, bool $write = false): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();
        $profile = $this->profileAccess->profile($workspace);
        $requiredModules = ($profile['family'] ?? null) === 'contracting'
            ? ['projects']
            : ['operations', 'inventory'];

        return $this->context(
            $workspaceId,
            $actor,
            $write,
            [],
            false,
            false,
            false,
            $requiredModules,
        );
    }

    private function canManageRequiredBranches(
        int $tenantId,
        int $workspaceId,
        int $actorId,
        array $branchIds,
    ): bool {
        foreach (array_unique($branchIds) as $branchId) {
            $branch = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $branchId)
                ->where('status', 'active')
                ->first(['id', 'organization_id']);

            if (! $branch) {
                return false;
            }

            $isOrganizationManager = DB::table('branch_memberships as membership')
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
                ->where('branches.status', 'active')
                ->where('branches.organization_id', $branch->organization_id)
                ->exists();

            $isBranchManager = DB::table('branch_memberships')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('branch_id', $branchId)
                ->where('user_id', $actorId)
                ->where('role', 'branch_manager')
                ->where('status', 'active')
                ->exists();

            if (! $isOrganizationManager && ! $isBranchManager) {
                return false;
            }
        }

        return true;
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

    /**
     * Resolve the branch scope of one or more active warehouses. A null result
     * means the set mixes branch-scoped and workspace-wide warehouses and must
     * not be managed by a branch-only role.
     *
     * @param  list<int>  $warehouseIds
     * @return list<int>|null
     */
    private function branchIdsForWarehouses(
        int $workspaceId,
        array $warehouseIds,
        bool $requireActive = true,
    ): ?array {
        $tenant = $this->currentTenant->require();
        $ids = array_values(array_unique(array_map('intval', $warehouseIds)));

        if ($ids === []) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'حداقل یک انبار معتبر انتخاب کنید.',
            ]);
        }

        $warehouses = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->whereIn('id', $ids)
            ->when($requireActive, static fn ($query) => $query->where('status', 'active'))
            ->get(['id', 'branch_id']);

        if ($warehouses->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'warehouse_id' => $requireActive
                    ? 'یکی از انبارها غیرفعال یا متعلق به این فضای کاری نیست.'
                    : 'یکی از انبارها متعلق به این فضای کاری نیست.',
            ]);
        }

        $hasWorkspaceWarehouse = $warehouses->contains(
            static fn ($warehouse): bool => $warehouse->branch_id === null,
        );

        $branchIds = $warehouses->pluck('branch_id')
            ->filter(static fn ($id): bool => $id !== null)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($hasWorkspaceWarehouse && $branchIds !== []) {
            return null;
        }

        return $branchIds;
    }

    private function branchIdsForOrder(int $workspaceId, string $table, int $orderId): ?array
    {
        if (! in_array($table, ['operations_purchase_orders', 'operations_sales_orders'], true)) {
            throw new \InvalidArgumentException('Unsupported operations order table.');
        }

        $tenant = $this->currentTenant->require();
        $warehouseId = DB::table($table)
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('id', $orderId)
            ->value('warehouse_id');

        abort_unless($warehouseId, 404);

        return $this->branchIdsForWarehouses($workspaceId, [(int) $warehouseId]);
    }

    private function lockWorkspaceForFinanceOperation(int $workspaceId): void
    {
        // Resolve the tenant ID from the already-established request context
        // without querying the tenants table. Under MySQL REPEATABLE READ,
        // CurrentTenant::require() performs a consistent read and can create a
        // stale snapshot before this workspace lock is acquired.
        $tenantId = $this->currentTenant->id();
        if ($tenantId === null) {
            throw new AuthorizationException('An active tenant is required to access this resource.');
        }

        Workspace::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($workspaceId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function assertFinanceWritePermission(int $workspaceId, User $actor): void
    {
        $tenant = $this->currentTenant->require();
        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->lockForUpdate()
            ->value('role');

        if (! $this->permissions->allows($role, 'finance.manage', $workspaceId)) {
            throw new AuthorizationException('برای عملیات مالی، مجوز مدیریت مالی Workspace لازم است.');
        }
    }

    private function branchIdForWarehouse(int $tenantId, int $workspaceId, int $warehouseId): ?int
    {
        $branchId = DB::table('operations_warehouses')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $warehouseId)
            ->value('branch_id');

        return $branchId === null ? null : (int) $branchId;
    }

    private function audit(int $tenantId, int $workspaceId, int $actorId, string $event, string $subject, int $id, array $metadata = []): void
    {
        $branchIds = [];

        foreach (['branch_id', 'from_branch_id', 'to_branch_id'] as $key) {
            if (array_key_exists($key, $metadata) && $metadata[$key] !== null) {
                $branchIds[] = $metadata[$key];
            }
        }

        if (array_key_exists('branch_ids', $metadata)) {
            if (! is_array($metadata['branch_ids'])) {
                throw new AuthorizationException('Audit branch references must be a list.');
            }

            array_push($branchIds, ...$metadata['branch_ids']);
        }

        foreach (array_unique($branchIds) as $branchId) {
            $branchId = filter_var($branchId, FILTER_VALIDATE_INT);

            if ($branchId === false || $branchId < 1 || ! DB::table('branches')
                ->where('id', $branchId)
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->exists()) {
                throw new AuthorizationException('Audit branch does not belong to the active Tenant and Workspace.');
            }
        }

        AuditEvent::query()->create([
            'tenant_id' => $tenantId, 'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId, 'event_key' => $event,
            'subject_type' => $subject, 'subject_id' => $id,
            'metadata' => $metadata, 'occurred_at' => now(),
        ]);
    }

    /**
     * Return only the party-directory data needed by its page. This route is
     * shared with contracting workspaces, which must not receive inventory,
     * purchasing, sales, cash-register, or financial datasets as a side effect.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function partyDirectoryData(int $workspaceId, User $actor, array $filters = []): array
    {
        [$tenant, $workspace] = $this->partyContext($workspaceId, $actor, false);
        $profile = $this->profileAccess->profile($workspace);
        $isContracting = ($profile['family'] ?? null) === 'contracting';
        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['id', 'currency', 'timezone', 'business_type']);

        if (! $organization) {
            abort(404);
        }

        $modulePermission = $isContracting
            ? 'projects'
            : (in_array($organization->business_type, ['retail', 'store', 'shop', 'market'], true)
                ? 'store'
                : 'operations');

        $hasAnyBranchMembership = DB::table('branch_memberships as membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'membership.branch_id')
                    ->on('branches.tenant_id', '=', 'membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'membership.workspace_id');
            })
            ->where('membership.tenant_id', $tenant->getKey())
            ->where('membership.workspace_id', $workspace->getKey())
            ->where('membership.user_id', $actor->getKey())
            ->where('membership.status', 'active')
            ->where('branches.status', 'active')
            ->exists();

        $canViewAllBranches = in_array($workspaceRole, ['owner', 'admin', 'manager'], true)
            || (! $hasAnyBranchMembership
                && $this->permissions->allows(
                    $workspaceRole,
                    $modulePermission.'.view',
                    (int) $workspace->getKey(),
                ));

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
            ->where('branches.status', 'active')
            ->where('branches.organization_id', $organization->id)
            ->exists();

        if ($canViewAllBranches || $isOrganizationManager) {
            $allowedBranchIds = null;
        } else {
            $allowedBranchIds = DB::table('branch_memberships as membership')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'membership.branch_id')
                        ->on('branches.tenant_id', '=', 'membership.tenant_id')
                        ->on('branches.workspace_id', '=', 'membership.workspace_id');
                })
                ->where('membership.tenant_id', $tenant->getKey())
                ->where('membership.workspace_id', $workspace->getKey())
                ->where('membership.user_id', $actor->getKey())
                ->where('membership.status', 'active')
                ->where('branches.status', 'active')
                ->pluck('membership.branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();

            if ($allowedBranchIds->isEmpty()) {
                throw new AuthorizationException('برای مشاهده طرف‌های تجاری، عضویت فعال در حداقل یک شعبه لازم است.');
            }
        }

        $search = trim((string) ($filters['search'] ?? ''));
        $status = in_array($filters['status'] ?? '', ['active', 'inactive'], true)
            ? $filters['status']
            : null;
        $partyKind = in_array($filters['party_kind'] ?? null, ['customer', 'supplier'], true)
            ? $filters['party_kind']
            : null;

        $partiesQuery = DB::table('operations_parties')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($partyKind, fn ($query) => $query->whereIn('type', [$partyKind, 'both']))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($nested) => $nested
                ->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->orderBy('name');

        if ($allowedBranchIds !== null && $isContracting) {
            $projectPartyReferences = function ($query) use ($allowedBranchIds): void {
                $query->selectRaw('1')
                    ->from('project_accounting_projects as scoped_projects')
                    ->whereColumn('scoped_projects.tenant_id', 'operations_parties.tenant_id')
                    ->whereColumn('scoped_projects.workspace_id', 'operations_parties.workspace_id')
                    ->whereIn('scoped_projects.branch_id', $allowedBranchIds)
                    ->where(function ($references): void {
                        $references
                            ->whereColumn('scoped_projects.client_party_id', 'operations_parties.id')
                            ->orWhereColumn('scoped_projects.contractor_party_id', 'operations_parties.id')
                            ->orWhereExists(function ($contracts): void {
                                $contracts->selectRaw('1')
                                    ->from('project_accounting_contracts as scoped_contracts')
                                    ->whereColumn('scoped_contracts.tenant_id', 'scoped_projects.tenant_id')
                                    ->whereColumn('scoped_contracts.workspace_id', 'scoped_projects.workspace_id')
                                    ->whereColumn('scoped_contracts.project_id', 'scoped_projects.id')
                                    ->whereColumn('scoped_contracts.counterparty_party_id', 'operations_parties.id');
                            });
                    });
            };

            $partiesQuery->whereExists($projectPartyReferences);
        } elseif ($allowedBranchIds !== null) {
            $salesPartyOrders = function ($query) use ($allowedBranchIds): void {
                $query->selectRaw('1')
                    ->from('operations_sales_orders as scoped_sales_orders')
                    ->join('operations_warehouses as scoped_sales_warehouses', function ($join): void {
                        $join->on('scoped_sales_warehouses.id', '=', 'scoped_sales_orders.warehouse_id')
                            ->on('scoped_sales_warehouses.tenant_id', '=', 'scoped_sales_orders.tenant_id')
                            ->on('scoped_sales_warehouses.workspace_id', '=', 'scoped_sales_orders.workspace_id');
                    })
                    ->whereColumn('scoped_sales_orders.party_id', 'operations_parties.id')
                    ->whereColumn('scoped_sales_orders.tenant_id', 'operations_parties.tenant_id')
                    ->whereColumn('scoped_sales_orders.workspace_id', 'operations_parties.workspace_id')
                    ->whereIn('scoped_sales_warehouses.branch_id', $allowedBranchIds);
            };
            $purchasePartyOrders = function ($query) use ($allowedBranchIds): void {
                $query->selectRaw('1')
                    ->from('operations_purchase_orders as scoped_purchase_orders')
                    ->join('operations_warehouses as scoped_purchase_warehouses', function ($join): void {
                        $join->on('scoped_purchase_warehouses.id', '=', 'scoped_purchase_orders.warehouse_id')
                            ->on('scoped_purchase_warehouses.tenant_id', '=', 'scoped_purchase_orders.tenant_id')
                            ->on('scoped_purchase_warehouses.workspace_id', '=', 'scoped_purchase_orders.workspace_id');
                    })
                    ->whereColumn('scoped_purchase_orders.party_id', 'operations_parties.id')
                    ->whereColumn('scoped_purchase_orders.tenant_id', 'operations_parties.tenant_id')
                    ->whereColumn('scoped_purchase_orders.workspace_id', 'operations_parties.workspace_id')
                    ->whereIn('scoped_purchase_warehouses.branch_id', $allowedBranchIds);
            };

            if ($partyKind === 'customer') {
                $partiesQuery->whereExists($salesPartyOrders);
            } elseif ($partyKind === 'supplier') {
                $partiesQuery->whereExists($purchasePartyOrders);
            } else {
                $partiesQuery->where(function ($query) use ($salesPartyOrders, $purchasePartyOrders): void {
                    $query->whereExists($salesPartyOrders)
                        ->orWhereExists($purchasePartyOrders);
                });
            }
        }

        $requestedPage = filter_var(
            $filters['page'] ?? request()->query('page', 1),
            FILTER_VALIDATE_INT,
        );
        $page = is_int($requestedPage) && $requestedPage > 0
            ? min($requestedPage, 1000)
            : 1;
        $parties = $partiesQuery->paginate(20, ['*'], 'page', $page)->withQueryString();
        $isWorkspaceWritable = $this->entitlements
            ->writableBusinessWorkspaceIds($tenant)
            ->contains((int) $workspace->getKey());
        $canManage = $isWorkspaceWritable
            && $this->permissions->allows(
                $workspaceRole,
                $modulePermission.'.manage',
                (int) $workspace->getKey(),
            );

        return [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'currency' => strtoupper((string) ($organization->currency ?? 'IRR')),
                'timezone' => (string) ($organization->timezone ?? 'Asia/Tehran'),
            ],
            'section' => 'parties',
            'partyKind' => $partyKind,
            'filters' => ['search' => $search, 'status' => $status],
            'canManage' => $canManage,
            'records' => [
                'parties' => $parties,
            ],
        ];
    }

    /**
     * Return a bounded, privacy-safe cash-shift directory for AI-assisted monitoring.
     *
     * @return array{workspace_name:string,total:int,truncated:bool,shifts:list<array{status:string,opened_at:string,closed_at:string,elapsed_seconds:int}>}
     */
    public function cashShiftDirectoryData(int $workspaceId, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);
        $this->profileAccess->assertSupportsAnyModule($workspace, ['operations', 'inventory']);

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        $tenantMember = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists()
            && DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();

        if (! $membership || ! $tenantMember) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace لازم است.');
        }

        if (! $this->permissions->allows((string) $membership->role, 'finance.view', (int) $workspace->getKey())
            && ! $this->permissions->allows((string) $membership->role, 'finance.manage', (int) $workspace->getKey())) {
            throw new AuthorizationException('مجوز مشاهده اطلاعات صندوق را ندارید.');
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['business_type']);

        if (! $organization) {
            abort(404);
        }

        $modulePermission = in_array($organization->business_type, ['retail', 'store', 'shop', 'market'], true)
            ? 'store'
            : 'operations';
        $hasActiveBranchMembership = DB::table('branch_memberships as membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'membership.branch_id')
                    ->on('branches.tenant_id', '=', 'membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'membership.workspace_id');
            })
            ->where('membership.tenant_id', $tenant->getKey())
            ->where('membership.workspace_id', $workspace->getKey())
            ->where('membership.user_id', $actor->getKey())
            ->where('membership.status', 'active')
            ->where('branches.status', 'active')
            ->exists();

        $canViewAllBranches = in_array((string) $membership->role, ['owner', 'admin', 'manager'], true)
            || (! $hasActiveBranchMembership
                && $this->permissions->allows((string) $membership->role, $modulePermission.'.view', (int) $workspace->getKey()));

        $allowedBranchIds = null;
        if (! $canViewAllBranches) {
            $allowedBranchIds = DB::table('branch_memberships as membership')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'membership.branch_id')
                        ->on('branches.tenant_id', '=', 'membership.tenant_id')
                        ->on('branches.workspace_id', '=', 'membership.workspace_id');
                })
                ->where('membership.tenant_id', $tenant->getKey())
                ->where('membership.workspace_id', $workspace->getKey())
                ->where('membership.user_id', $actor->getKey())
                ->where('membership.status', 'active')
                ->where('branches.status', 'active')
                ->pluck('membership.branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();

            if ($allowedBranchIds->isEmpty()) {
                throw new AuthorizationException('برای مشاهده صندوق، عضویت فعال در حداقل یک شعبه لازم است.');
            }
        }

        $query = DB::table('operations_cash_shifts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($allowedBranchIds !== null, fn ($builder) => $builder->whereIn('branch_id', $allowedBranchIds));

        $total = (clone $query)->count();
        $nowTimestamp = now()->getTimestamp();
        $shifts = $query
            ->orderByDesc('id')
            ->limit(20)
            ->get(['status', 'opened_at', 'closed_at'])
            ->map(static function (object $shift) use ($nowTimestamp): array {
                $openedAt = strtotime((string) $shift->opened_at);
                $endedAt = $shift->closed_at !== null
                    ? strtotime((string) $shift->closed_at)
                    : $nowTimestamp;

                return [
                    'status' => mb_substr((string) $shift->status, 0, 24, 'UTF-8'),
                    'opened_at' => mb_substr((string) $shift->opened_at, 0, 40, 'UTF-8'),
                    'closed_at' => mb_substr((string) ($shift->closed_at ?? ''), 0, 40, 'UTF-8'),
                    'elapsed_seconds' => max(0, $endedAt - $openedAt),
                ];
            })
            ->values()
            ->all();

        return [
            'workspace_name' => (string) $workspace->name,
            'total' => $total,
            'truncated' => $total > count($shifts),
            'shifts' => $shifts,
        ];
    }

    public function pageData(int $workspaceId, User $actor, string $section, array $filters = []): array
    {
        if ($section === 'parties') {
            return $this->partyDirectoryData($workspaceId, $actor, $filters);
        }

        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $scope = fn ($query) => $query->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id);
        $this->ensureStandardUnits((int) $tenant->getKey(), (int) $workspace->getKey());
        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        $hasAnyBranchMembership = DB::table('branch_memberships as membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'membership.branch_id')
                    ->on('branches.tenant_id', '=', 'membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'membership.workspace_id');
            })
            ->where('membership.tenant_id', $tenant->getKey())
            ->where('membership.workspace_id', $workspace->getKey())
            ->where('membership.user_id', $actor->getKey())
            ->where('membership.status', 'active')
            ->where('branches.status', 'active')
            ->exists();

        $businessType = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('business_type');
        $modulePermission = in_array($businessType, ['retail', 'store', 'shop', 'market'], true)
            ? 'store'
            : 'operations';
        $canViewAllBranches = in_array($workspaceRole, ['owner', 'admin', 'manager'], true)
            || (! $hasAnyBranchMembership && $this->permissions->allows($workspaceRole, $modulePermission.'.view', (int) $workspace->getKey()));
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['id', 'currency', 'timezone']);

        $isOrganizationManager = $organization && DB::table('branch_memberships as membership')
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
            ->where('branches.status', 'active')
            ->where('branches.organization_id', $organization->id)
            ->exists();

        if ($canViewAllBranches || $isOrganizationManager) {
            $allowedBranchIds = null;
        } else {
            $allowedBranchIds = DB::table('branch_memberships as membership')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'membership.branch_id')
                        ->on('branches.tenant_id', '=', 'membership.tenant_id')
                        ->on('branches.workspace_id', '=', 'membership.workspace_id');
                })
                ->where('membership.tenant_id', $tenant->getKey())
                ->where('membership.workspace_id', $workspace->getKey())
                ->where('membership.user_id', $actor->getKey())
                ->where('membership.status', 'active')
                ->where('branches.status', 'active')
                ->pluck('membership.branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();

            if ($allowedBranchIds->isEmpty()) {
                throw new AuthorizationException('برای مشاهده عملیات، عضویت فعال در حداقل یک شعبه لازم است.');
            }
        }

        $canManageFinancials = $this->permissions->allows($workspaceRole, 'finance.manage', (int) $workspace->getKey());
        $canViewFinancials = $this->permissions->allows($workspaceRole, 'finance.view', (int) $workspace->getKey())
            || $canManageFinancials;
        $canManageWorkspaceOperations = $this->permissions->allows($workspaceRole, $modulePermission.'.manage', (int) $workspace->getKey());

        if ($canManageWorkspaceOperations) {
            $inventoryManageBranchIds = DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->pluck('id');
        } elseif ($isOrganizationManager) {
            $inventoryManageBranchIds = DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('organization_id', $organization->id)
                ->where('status', 'active')
                ->pluck('id');
        } else {
            $inventoryManageBranchIds = DB::table('branch_memberships as membership')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'membership.branch_id')
                        ->on('branches.tenant_id', '=', 'membership.tenant_id')
                        ->on('branches.workspace_id', '=', 'membership.workspace_id');
                })
                ->where('membership.tenant_id', $tenant->getKey())
                ->where('membership.workspace_id', $workspace->getKey())
                ->where('membership.user_id', $actor->getKey())
                ->where('membership.status', 'active')
                ->where('branches.status', 'active')
                ->whereIn('membership.role', ['branch_manager', 'organization_manager'])
                ->pluck('membership.branch_id');
        }

        $inventoryManageBranchIds = $inventoryManageBranchIds
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();
        $isWorkspaceWritable = $this->entitlements
            ->writableBusinessWorkspaceIds($tenant)
            ->contains((int) $workspace->getKey());

        if (! $isWorkspaceWritable) {
            $canManageWorkspaceOperations = false;
            $inventoryManageBranchIds = collect();
        }

        $canManageInventory = $isWorkspaceWritable
            && ($canManageWorkspaceOperations || $isOrganizationManager || $inventoryManageBranchIds->isNotEmpty());
        $search = trim((string) ($filters['search'] ?? ''));
        $status = in_array($filters['status'] ?? '', ['active', 'inactive'], true) ? $filters['status'] : null;
        $partyKind = in_array($filters['party_kind'] ?? null, ['customer', 'supplier'], true)
            ? $filters['party_kind']
            : null;
        $partiesQuery = $scope(DB::table('operations_parties'))
            ->when($partyKind, fn ($query) => $query->whereIn('type', [$partyKind, 'both']))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($nested) => $nested
                ->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->orderBy('name');

        // Parties are Workspace-wide records, but a Branch-scoped member may
        // only discover partners already referenced by documents in their own
        // branches. Customer and supplier directories use their matching document
        // type so a supplier-only relationship does not reveal a customer record.
        if ($allowedBranchIds !== null) {
            $salesPartyOrders = function ($query) use ($allowedBranchIds): void {
                $query->selectRaw('1')
                    ->from('operations_sales_orders as scoped_sales_orders')
                    ->join('operations_warehouses as scoped_sales_warehouses', function ($join): void {
                        $join->on('scoped_sales_warehouses.id', '=', 'scoped_sales_orders.warehouse_id')
                            ->on('scoped_sales_warehouses.tenant_id', '=', 'scoped_sales_orders.tenant_id')
                            ->on('scoped_sales_warehouses.workspace_id', '=', 'scoped_sales_orders.workspace_id');
                    })
                    ->whereColumn('scoped_sales_orders.party_id', 'operations_parties.id')
                    ->whereColumn('scoped_sales_orders.tenant_id', 'operations_parties.tenant_id')
                    ->whereColumn('scoped_sales_orders.workspace_id', 'operations_parties.workspace_id')
                    ->whereIn('scoped_sales_warehouses.branch_id', $allowedBranchIds);
            };

            $purchasePartyOrders = function ($query) use ($allowedBranchIds): void {
                $query->selectRaw('1')
                    ->from('operations_purchase_orders as scoped_purchase_orders')
                    ->join('operations_warehouses as scoped_purchase_warehouses', function ($join): void {
                        $join->on('scoped_purchase_warehouses.id', '=', 'scoped_purchase_orders.warehouse_id')
                            ->on('scoped_purchase_warehouses.tenant_id', '=', 'scoped_purchase_orders.tenant_id')
                            ->on('scoped_purchase_warehouses.workspace_id', '=', 'scoped_purchase_orders.workspace_id');
                    })
                    ->whereColumn('scoped_purchase_orders.party_id', 'operations_parties.id')
                    ->whereColumn('scoped_purchase_orders.tenant_id', 'operations_parties.tenant_id')
                    ->whereColumn('scoped_purchase_orders.workspace_id', 'operations_parties.workspace_id')
                    ->whereIn('scoped_purchase_warehouses.branch_id', $allowedBranchIds);
            };

            if ($partyKind === 'customer') {
                $partiesQuery->whereExists($salesPartyOrders);
            } elseif ($partyKind === 'supplier') {
                $partiesQuery->whereExists($purchasePartyOrders);
            } else {
                $partiesQuery->where(function ($query) use ($salesPartyOrders, $purchasePartyOrders): void {
                    $query->whereExists($salesPartyOrders)
                        ->orWhereExists($purchasePartyOrders);
                });
            }
        }

        $parties = $partiesQuery->paginate(20)->withQueryString();
        $productsQuery = DB::table('operations_products')
            ->where('operations_products.tenant_id', $tenant->id)
            ->where('operations_products.workspace_id', $workspace->id)
            ->leftJoin('operations_categories', function ($join): void {
                $join->on('operations_categories.id', '=', 'operations_products.category_id')
                    ->on('operations_categories.tenant_id', '=', 'operations_products.tenant_id')
                    ->on('operations_categories.workspace_id', '=', 'operations_products.workspace_id');
            })
            ->leftJoin('operations_units', function ($join): void {
                $join->on('operations_units.id', '=', 'operations_products.unit_id')
                    ->on('operations_units.tenant_id', '=', 'operations_products.tenant_id')
                    ->on('operations_units.workspace_id', '=', 'operations_products.workspace_id');
            })
            ->select(
                'operations_products.*',
                'operations_categories.name as category_name',
                'operations_units.name as unit_name',
                'operations_units.code as unit_code',
                'operations_units.symbol as unit_symbol',
                'operations_units.category as unit_category',
                'operations_units.dimension as unit_dimension',
                'operations_units.ucum_code as unit_ucum_code',
            )
            ->when($status, fn ($query) => $query->where('operations_products.status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($nested) => $nested
                ->where('operations_products.name', 'like', "%{$search}%")
                ->orWhere('operations_products.sku', 'like', "%{$search}%")
                ->orWhere('operations_products.barcode', 'like', "%{$search}%")))
            ->orderBy('operations_products.name');
        $products = $productsQuery->paginate(20)->withQueryString();

        $warehousesQuery = DB::table('operations_warehouses')
            ->where('operations_warehouses.tenant_id', $tenant->id)
            ->where('operations_warehouses.workspace_id', $workspace->id)
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'operations_warehouses.branch_id')
                    ->on('branches.tenant_id', '=', 'operations_warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'operations_warehouses.workspace_id');
            })
            ->select('operations_warehouses.*', 'branches.name as branch_name')
            ->orderBy('operations_warehouses.name');
        if ($allowedBranchIds !== null) {
            $warehousesQuery->whereIn('operations_warehouses.branch_id', $allowedBranchIds);
        }
        $guideWarehouseQuery = (clone $warehousesQuery)
            ->where('operations_warehouses.status', 'active');
        if (! $canManageInventory) {
            $guideWarehouseQuery->whereRaw('1 = 0');
        } elseif (! $canManageWorkspaceOperations && ! $isOrganizationManager) {
            $guideWarehouseQuery->whereIn(
                'operations_warehouses.branch_id',
                $inventoryManageBranchIds,
            );
        }
        $guideActiveWarehousesCount = $guideWarehouseQuery->count();
        $warehouses = $warehousesQuery->get();
        $visibleWarehouseIds = $warehouses->pluck('id')->map(static fn ($id): int => (int) $id);
        $guideCounts = [
            'activeCatalogItems' => $scope(DB::table('operations_products'))
                ->where('status', 'active')
                ->count(),
            'activeInventoryProducts' => $scope(DB::table('operations_products'))
                ->where('type', 'product')
                ->where('track_inventory', true)
                ->where('status', 'active')
                ->count(),
            'activeWarehouses' => $guideActiveWarehousesCount,
            'activeParties' => (clone $partiesQuery)
                ->where('status', 'active')
                ->count(),
        ];
        $balancesQuery = DB::table('operations_stock_balances')->where('operations_stock_balances.tenant_id', $tenant->id)->where('operations_stock_balances.workspace_id', $workspace->id);
        if ($allowedBranchIds !== null) {
            $balancesQuery->whereIn('operations_stock_balances.warehouse_id', $visibleWarehouseIds);
        }
        $balances = $balancesQuery->join('operations_products', function ($join) {
            $join->on('operations_products.id', '=', 'operations_stock_balances.product_id')
                ->on('operations_products.tenant_id', '=', 'operations_stock_balances.tenant_id')
                ->on('operations_products.workspace_id', '=', 'operations_stock_balances.workspace_id');
        })->leftJoin('operations_units as stock_units', function ($join): void {
            $join->on('stock_units.id', '=', 'operations_products.unit_id')
                ->on('stock_units.tenant_id', '=', 'operations_products.tenant_id')
                ->on('stock_units.workspace_id', '=', 'operations_products.workspace_id');
        })->join('operations_warehouses', function ($join) {
            $join->on('operations_warehouses.id', '=', 'operations_stock_balances.warehouse_id')
                ->on('operations_warehouses.tenant_id', '=', 'operations_stock_balances.tenant_id')
                ->on('operations_warehouses.workspace_id', '=', 'operations_stock_balances.workspace_id');
        })->select(
            'operations_stock_balances.id',
            'operations_stock_balances.tenant_id',
            'operations_stock_balances.workspace_id',
            'operations_stock_balances.warehouse_id',
            'operations_stock_balances.product_id',
            'operations_stock_balances.quantity',
            'operations_stock_balances.reserved_quantity',
            'operations_stock_balances.created_at',
            'operations_stock_balances.updated_at',
            'operations_products.name as product_name',
            'operations_products.sku',
            'operations_products.barcode',
            'stock_units.name as unit_name',
            'stock_units.symbol as unit_symbol',
            'operations_warehouses.name as warehouse_name',
        )->selectRaw('(operations_stock_balances.quantity - operations_stock_balances.reserved_quantity) as available_quantity')
            ->orderBy('operations_products.name')->paginate(20)->withQueryString();
        $movementsQuery = DB::table('operations_inventory_movements')
            ->where('operations_inventory_movements.tenant_id', $tenant->id)
            ->where('operations_inventory_movements.workspace_id', $workspace->id);
        if ($allowedBranchIds !== null) {
            $movementsQuery->whereIn('operations_inventory_movements.warehouse_id', $visibleWarehouseIds);
        }
        $movements = $movementsQuery
            ->join('operations_products', function ($join) {
                $join->on('operations_products.id', '=', 'operations_inventory_movements.product_id')
                    ->on('operations_products.tenant_id', '=', 'operations_inventory_movements.tenant_id')
                    ->on('operations_products.workspace_id', '=', 'operations_inventory_movements.workspace_id');
            })
            ->leftJoin('operations_units as entered_units', function ($join): void {
                $join->on('entered_units.id', '=', 'operations_inventory_movements.entered_unit_id')
                    ->on('entered_units.tenant_id', '=', 'operations_inventory_movements.tenant_id')
                    ->on('entered_units.workspace_id', '=', 'operations_inventory_movements.workspace_id');
            })
            ->leftJoin('operations_units as stock_units', function ($join): void {
                $join->on('stock_units.id', '=', 'operations_products.unit_id')
                    ->on('stock_units.tenant_id', '=', 'operations_products.tenant_id')
                    ->on('stock_units.workspace_id', '=', 'operations_products.workspace_id');
            })
            ->join('operations_warehouses', function ($join) {
                $join->on('operations_warehouses.id', '=', 'operations_inventory_movements.warehouse_id')
                    ->on('operations_warehouses.tenant_id', '=', 'operations_inventory_movements.tenant_id')
                    ->on('operations_warehouses.workspace_id', '=', 'operations_inventory_movements.workspace_id');
            })
            ->select(
                'operations_inventory_movements.id',
                'operations_inventory_movements.tenant_id',
                'operations_inventory_movements.workspace_id',
                'operations_inventory_movements.warehouse_id',
                'operations_inventory_movements.product_id',
                'operations_inventory_movements.type',
                'operations_inventory_movements.quantity',
                'operations_inventory_movements.entered_quantity',
                'operations_inventory_movements.entered_unit_id',
                'operations_inventory_movements.unit_conversion_factor',
                'entered_units.name as entered_unit_name',
                'entered_units.symbol as entered_unit_symbol',
                'stock_units.symbol as product_unit_symbol',
                'stock_units.ucum_code as product_unit_ucum_code',
                'stock_units.name as stock_unit_name',
                'stock_units.symbol as stock_unit_symbol',
                'operations_inventory_movements.reference_type',
                'operations_inventory_movements.reference_id',
                'operations_inventory_movements.idempotency_key',
                'operations_inventory_movements.created_by',
                'operations_inventory_movements.created_at',
                'operations_inventory_movements.updated_at',
                'operations_products.name as product_name',
                'operations_products.unit as product_unit',
                'operations_warehouses.name as warehouse_name',
            )
            ->orderByDesc('operations_inventory_movements.id')
            ->paginate(20)
            ->withQueryString();

        $movementIds = $movements->getCollection()
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $traceabilityByMovement = [];
        if ($movementIds !== []) {
            $traceabilityByMovement = DB::table('operations_inventory_movement_traceability as allocation')
                ->join('operations_inventory_traceability_units as traceability_units', function ($join): void {
                    $join->on('traceability_units.id', '=', 'allocation.traceability_unit_id')
                        ->on('traceability_units.tenant_id', '=', 'allocation.tenant_id')
                        ->on('traceability_units.workspace_id', '=', 'allocation.workspace_id')
                        ->on('traceability_units.product_id', '=', 'allocation.product_id');
                })
                ->where('allocation.tenant_id', $tenant->getKey())
                ->where('allocation.workspace_id', $workspace->getKey())
                ->whereIn('allocation.movement_id', $movementIds)
                ->orderBy('allocation.movement_id')
                ->orderBy('allocation.id')
                ->get([
                    'allocation.movement_id',
                    'allocation.product_id',
                    'allocation.quantity',
                    'traceability_units.kind',
                    'traceability_units.identifier',
                    'traceability_units.lot_code',
                    'traceability_units.expiry_ai',
                    'traceability_units.production_ai',
                    'traceability_units.packaging_ai',
                    'traceability_units.best_before_ai',
                    'traceability_units.sell_by_ai',
                ])
                ->groupBy('movement_id')
                ->map(static fn ($rows): array => $rows->map(static fn ($row): array => [
                    'product_id' => (int) $row->product_id,
                    'kind' => (string) $row->kind,
                    'identifier' => (string) $row->identifier,
                    'lot_code' => $row->lot_code !== null ? (string) $row->lot_code : null,
                    'quantity' => Decimal::add((string) $row->quantity, '0'),
                    'expiry_ai' => $row->expiry_ai !== null ? (string) $row->expiry_ai : null,
                    'production_ai' => $row->production_ai !== null ? (string) $row->production_ai : null,
                    'packaging_ai' => $row->packaging_ai !== null ? (string) $row->packaging_ai : null,
                    'best_before_ai' => $row->best_before_ai !== null ? (string) $row->best_before_ai : null,
                    'sell_by_ai' => $row->sell_by_ai !== null ? (string) $row->sell_by_ai : null,
                ])->values()->all())
                ->all();
        }

        $movements->getCollection()->transform(static function ($movement) use ($traceabilityByMovement) {
            $movement->traceability = $traceabilityByMovement[(string) $movement->id] ?? [];

            return $movement;
        });

        $traceabilityBalancesQuery = DB::table('operations_inventory_traceability_units as units')
            ->join('operations_inventory_movement_traceability as allocations', function ($join): void {
                $join->on('allocations.traceability_unit_id', '=', 'units.id')
                    ->on('allocations.tenant_id', '=', 'units.tenant_id')
                    ->on('allocations.workspace_id', '=', 'units.workspace_id')
                    ->on('allocations.product_id', '=', 'units.product_id');
            })
            ->join('operations_inventory_movements as movements', function ($join): void {
                $join->on('movements.id', '=', 'allocations.movement_id')
                    ->on('movements.tenant_id', '=', 'allocations.tenant_id')
                    ->on('movements.workspace_id', '=', 'allocations.workspace_id')
                    ->on('movements.product_id', '=', 'allocations.product_id');
            })
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'units.product_id')
                    ->on('products.tenant_id', '=', 'units.tenant_id')
                    ->on('products.workspace_id', '=', 'units.workspace_id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'movements.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'movements.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'movements.workspace_id');
            })
            ->where('units.tenant_id', $tenant->getKey())
            ->where('units.workspace_id', $workspace->getKey());
        if ($allowedBranchIds !== null) {
            $traceabilityBalancesQuery->whereIn('movements.warehouse_id', $visibleWarehouseIds);
        }
        $traceabilityBalances = $traceabilityBalancesQuery
            ->select([
                'units.id',
                'units.product_id',
                'units.kind',
                'units.identifier',
                'units.lot_code',
                'units.expiry_ai',
                'units.best_before_ai',
                'products.name as product_name',
                'products.sku',
                'warehouses.id as warehouse_id',
                'warehouses.name as warehouse_name',
            ])
            ->selectRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) as on_hand_quantity',
            )
            ->groupBy(
                'units.id',
                'units.product_id',
                'units.kind',
                'units.identifier',
                'units.lot_code',
                'units.expiry_ai',
                'units.best_before_ai',
                'products.name',
                'products.sku',
                'warehouses.id',
                'warehouses.name',
            )
            ->havingRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) > 0',
            )
            ->orderByRaw('CASE WHEN units.expiry_ai IS NULL THEN 1 ELSE 0 END')
            ->orderBy('units.expiry_ai')
            ->orderBy('units.id')
            ->paginate(50)
            ->withQueryString();

        $purchaseOrdersQuery = DB::table('operations_purchase_orders')
            ->where('operations_purchase_orders.tenant_id', $tenant->id)
            ->where('operations_purchase_orders.workspace_id', $workspace->id)
            ->leftJoin('operations_parties', function ($join): void {
                $join->on('operations_parties.id', '=', 'operations_purchase_orders.party_id')
                    ->on('operations_parties.tenant_id', '=', 'operations_purchase_orders.tenant_id')
                    ->on('operations_parties.workspace_id', '=', 'operations_purchase_orders.workspace_id');
            })
            ->leftJoin('operations_warehouses as order_warehouses', function ($join): void {
                $join->on('order_warehouses.id', '=', 'operations_purchase_orders.warehouse_id')
                    ->on('order_warehouses.tenant_id', '=', 'operations_purchase_orders.tenant_id')
                    ->on('order_warehouses.workspace_id', '=', 'operations_purchase_orders.workspace_id');
            })
            ->select([
                'operations_purchase_orders.id',
                'operations_purchase_orders.tenant_id',
                'operations_purchase_orders.workspace_id',
                'operations_purchase_orders.party_id',
                'operations_purchase_orders.warehouse_id',
                'operations_purchase_orders.number',
                'operations_purchase_orders.status',
                ...($canViewFinancials ? ['operations_purchase_orders.total_amount'] : []),
                'operations_purchase_orders.currency',
                'operations_purchase_orders.created_by',
                'operations_purchase_orders.posted_at',
                'operations_purchase_orders.created_at',
                'operations_purchase_orders.updated_at',
                'operations_purchase_orders.idempotency_key',
                'operations_parties.name as party_name',
            ]);

        $salesOrdersQuery = DB::table('operations_sales_orders')
            ->where('operations_sales_orders.tenant_id', $tenant->id)
            ->where('operations_sales_orders.workspace_id', $workspace->id)
            ->leftJoin('operations_parties', function ($join): void {
                $join->on('operations_parties.id', '=', 'operations_sales_orders.party_id')
                    ->on('operations_parties.tenant_id', '=', 'operations_sales_orders.tenant_id')
                    ->on('operations_parties.workspace_id', '=', 'operations_sales_orders.workspace_id');
            })
            ->leftJoin('operations_warehouses as order_warehouses', function ($join): void {
                $join->on('order_warehouses.id', '=', 'operations_sales_orders.warehouse_id')
                    ->on('order_warehouses.tenant_id', '=', 'operations_sales_orders.tenant_id')
                    ->on('order_warehouses.workspace_id', '=', 'operations_sales_orders.workspace_id');
            })
            ->select([
                'operations_sales_orders.id',
                'operations_sales_orders.tenant_id',
                'operations_sales_orders.workspace_id',
                'operations_sales_orders.party_id',
                'operations_sales_orders.warehouse_id',
                'operations_sales_orders.number',
                'operations_sales_orders.status',
                ...($canViewFinancials ? [
                    'operations_sales_orders.total_amount',
                    'operations_sales_orders.gross_total_amount',
                    'operations_sales_orders.discount_total_amount',
                    'operations_sales_orders.discount_reason',
                ] : []),
                'operations_sales_orders.discount_approval_required_level',
                'operations_sales_orders.discount_approval_completed_level',
                'operations_sales_orders.discount_approval_status',
                'operations_sales_orders.currency',
                'operations_sales_orders.created_by',
                'operations_sales_orders.posted_at',
                'operations_sales_orders.created_at',
                'operations_sales_orders.updated_at',
                'operations_sales_orders.idempotency_key',
                'operations_parties.name as party_name',
            ]);

        if ($allowedBranchIds !== null) {
            $purchaseOrdersQuery->whereIn('order_warehouses.branch_id', $allowedBranchIds);
            $salesOrdersQuery->whereIn('order_warehouses.branch_id', $allowedBranchIds);
        }

        $orders = $section === 'purchasing'
            ? $purchaseOrdersQuery->orderByDesc('operations_purchase_orders.id')->paginate(20)->withQueryString()
            : $salesOrdersQuery->orderByDesc('operations_sales_orders.id')->paginate(20)->withQueryString();
        $orderItemsTable = $section === 'purchasing' ? 'operations_purchase_order_items' : 'operations_sales_order_items';
        $orderKey = $section === 'purchasing' ? 'purchase_order_id' : 'sale_order_id';
        $orderIds = collect($orders->items())->pluck('id')->all();

        if ($section === 'purchasing' && $canViewFinancials && $orderIds !== []) {
            $purchaseReturnHistory = DB::table('operations_purchase_returns as purchase_returns')
                ->leftJoin('financial_purchase_return_refunds as refunds', function ($join): void {
                    $join->on('refunds.purchase_return_id', '=', 'purchase_returns.id')
                        ->on('refunds.tenant_id', '=', 'purchase_returns.tenant_id')
                        ->on('refunds.workspace_id', '=', 'purchase_returns.workspace_id');
                })
                ->leftJoin('financial_purchase_return_refund_reversals as reversals', function ($join): void {
                    $join->on('reversals.refund_id', '=', 'refunds.id')
                        ->on('reversals.tenant_id', '=', 'refunds.tenant_id')
                        ->on('reversals.workspace_id', '=', 'refunds.workspace_id');
                })
                ->where('purchase_returns.tenant_id', $tenant->getKey())
                ->where('purchase_returns.workspace_id', $workspace->getKey())
                ->whereIn('purchase_returns.purchase_order_id', $orderIds)
                ->orderBy('purchase_returns.id')
                ->get([
                    'purchase_returns.id',
                    'purchase_returns.purchase_order_id',
                    'purchase_returns.reason',
                    'purchase_returns.created_at',
                    'refunds.id as cash_refund_id',
                    'refunds.amount as cash_refund_amount',
                    'refunds.currency as cash_refund_currency',
                    'refunds.journal_entry_id as cash_refund_journal_entry_id',
                    'reversals.reversal_journal_entry_id',
                    'reversals.reason as reversal_reason',
                    'reversals.created_at as reversed_at',
                ])
                ->groupBy('purchase_order_id');

            $orders->getCollection()->transform(static function (object $order) use ($purchaseReturnHistory): object {
                $order->purchase_returns = $purchaseReturnHistory->get((int) $order->id, collect())->values()->all();

                return $order;
            });
        }

        $orderItemsQuery = DB::table($orderItemsTable)->where($orderItemsTable.'.tenant_id', $tenant->id)->where($orderItemsTable.'.workspace_id', $workspace->id)->whereIn($orderItemsTable.'.'.$orderKey, $orderIds)
            ->join('operations_products', function ($join) use ($orderItemsTable) {
                $join->on('operations_products.id', '=', $orderItemsTable.'.product_id')->on('operations_products.tenant_id', '=', $orderItemsTable.'.tenant_id')->on('operations_products.workspace_id', '=', $orderItemsTable.'.workspace_id');
            })
            ->leftJoin('operations_units as entered_units', function ($join) use ($orderItemsTable): void {
                $join->on('entered_units.id', '=', $orderItemsTable.'.entered_unit_id')
                    ->on('entered_units.tenant_id', '=', $orderItemsTable.'.tenant_id')
                    ->on('entered_units.workspace_id', '=', $orderItemsTable.'.workspace_id');
            })
            ->leftJoin('operations_units as stock_units', function ($join) use ($orderItemsTable): void {
                $join->on('stock_units.id', '=', 'operations_products.unit_id')
                    ->on('stock_units.tenant_id', '=', $orderItemsTable.'.tenant_id')
                    ->on('stock_units.workspace_id', '=', $orderItemsTable.'.workspace_id');
            })
            ->select([
                $orderItemsTable.'.id',
                $orderItemsTable.'.tenant_id',
                $orderItemsTable.'.workspace_id',
                $orderItemsTable.'.'.$orderKey,
                $orderItemsTable.'.product_id',
                $orderItemsTable.'.quantity',
                $orderItemsTable.'.entered_quantity',
                $orderItemsTable.'.entered_unit_id',
                $orderItemsTable.'.unit_conversion_factor',
                'entered_units.name as entered_unit_name',
                'entered_units.symbol as entered_unit_symbol',
                $orderItemsTable.'.returned_quantity',
                ...($canViewFinancials ? [
                    $orderItemsTable.'.entered_unit_price',
                    $orderItemsTable.'.unit_price',
                    ...($section === 'sales' ? [
                        $orderItemsTable.'.discount_percent',
                        $orderItemsTable.'.discount_amount',
                        $orderItemsTable.'.unit_cost_snapshot',
                        $orderItemsTable.'.gross_margin_percent_snapshot',
                        $orderItemsTable.'.margin_currency',
                    ] : []),
                ] : []),
                $orderItemsTable.'.created_at',
                $orderItemsTable.'.updated_at',
                'operations_products.name as product_name',
                'operations_products.sku',
                'operations_products.unit as product_unit',
                'operations_products.unit_id as product_unit_id',
            ]);
        if ($section === 'purchasing') {
            $orderItemsQuery->addSelect(['received_quantity' => DB::table('operations_purchase_receipt_items')->selectRaw('COALESCE(SUM(quantity), 0)')->whereColumn('purchase_order_item_id', $orderItemsTable.'.id')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)]);
        }
        $orderItems = $orderItemsQuery->orderBy($orderItemsTable.'.id')->get();

        $supplierPayables = $section === 'purchasing' && $canViewFinancials && $orderIds !== []
            ? DB::table('financial_payables as payables')
                ->join('operations_purchase_orders as purchase_orders', function ($join): void {
                    $join->on('purchase_orders.id', '=', 'payables.purchase_order_id')
                        ->on('purchase_orders.tenant_id', '=', 'payables.tenant_id')
                        ->on('purchase_orders.workspace_id', '=', 'payables.workspace_id')
                        ->on('purchase_orders.currency', '=', 'payables.currency')
                        ->on('purchase_orders.party_id', '=', 'payables.supplier_party_id');
                })
                ->join('operations_warehouses as purchase_warehouses', function ($join): void {
                    $join->on('purchase_warehouses.id', '=', 'purchase_orders.warehouse_id')
                        ->on('purchase_warehouses.tenant_id', '=', 'purchase_orders.tenant_id')
                        ->on('purchase_warehouses.workspace_id', '=', 'purchase_orders.workspace_id');
                })
                ->where(function ($query): void {
                    $query->whereColumn('payables.branch_id', 'purchase_warehouses.branch_id')
                        ->orWhere(function ($query): void {
                            $query->whereNull('payables.branch_id')
                                ->whereNull('purchase_warehouses.branch_id');
                        });
                })
                ->where('payables.tenant_id', $tenant->getKey())
                ->where('payables.workspace_id', $workspace->getKey())
                ->whereIn('payables.purchase_order_id', $orderIds)
                ->whereNull('payables.payroll_slip_id')
                ->whereNotNull('payables.journal_entry_id')
                ->whereNotNull('payables.purchase_receipt_id')
                ->whereIn('payables.status', ['open', 'partially_paid'])
                ->whereRaw('payables.total_amount > payables.paid_amount')
                ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('payables.branch_id', $allowedBranchIds))
                ->orderBy('payables.purchase_order_id')
                ->orderByDesc('payables.id')
                ->limit(400)
                ->get([
                    'payables.id',
                    'payables.purchase_order_id',
                    'payables.purchase_receipt_id',
                    'payables.document_number',
                    'payables.currency',
                    'payables.total_amount',
                    'payables.paid_amount',
                    'payables.due_date',
                ])
                ->map(static fn (object $payable): array => [
                    'id' => (int) $payable->id,
                    'purchaseOrderId' => (int) $payable->purchase_order_id,
                    'purchaseReceiptId' => (int) $payable->purchase_receipt_id,
                    'documentNumber' => (string) $payable->document_number,
                    'currency' => (string) $payable->currency,
                    'remaining' => Decimal::subtract((string) $payable->total_amount, (string) $payable->paid_amount),
                    'dueDate' => (string) $payable->due_date,
                ])->values()
            : collect();

        if ($supplierPayables->isNotEmpty()) {
            $receiptIds = $supplierPayables
                ->pluck('purchaseReceiptId')
                ->filter(static fn ($id): bool => $id !== null)
                ->unique()
                ->values()
                ->all();

            if ($receiptIds !== []) {
                $allocatedReturns = DB::table('operations_purchase_return_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereNotNull('purchase_receipt_item_id')
                    ->select('tenant_id', 'workspace_id', 'purchase_receipt_item_id')
                    ->selectRaw('SUM(quantity) AS returned_quantity')
                    ->groupBy('tenant_id', 'workspace_id', 'purchase_receipt_item_id');

                $legacyReturns = DB::table('operations_purchase_return_items as return_items')
                    ->join('operations_purchase_returns as purchase_returns', function ($join): void {
                        $join->on('purchase_returns.id', '=', 'return_items.purchase_return_id')
                            ->on('purchase_returns.tenant_id', '=', 'return_items.tenant_id')
                            ->on('purchase_returns.workspace_id', '=', 'return_items.workspace_id');
                    })
                    ->where('return_items.tenant_id', $tenant->getKey())
                    ->where('return_items.workspace_id', $workspace->getKey())
                    ->whereIn('purchase_returns.purchase_order_id', $orderIds)
                    ->whereNull('return_items.purchase_receipt_item_id')
                    ->select([
                        'return_items.tenant_id',
                        'return_items.workspace_id',
                        'purchase_returns.purchase_order_id',
                        'return_items.purchase_order_item_id',
                    ])
                    ->selectRaw('SUM(return_items.quantity) AS returned_quantity')
                    ->groupBy(
                        'return_items.tenant_id',
                        'return_items.workspace_id',
                        'purchase_returns.purchase_order_id',
                        'return_items.purchase_order_item_id',
                    );

                $receiptItemsByReceipt = DB::table('operations_purchase_receipt_items as receipt_items')
                    ->join('operations_purchase_receipts as receipts', function ($join): void {
                        $join->on('receipts.id', '=', 'receipt_items.receipt_id')
                            ->on('receipts.tenant_id', '=', 'receipt_items.tenant_id')
                            ->on('receipts.workspace_id', '=', 'receipt_items.workspace_id');
                    })
                    ->join('operations_purchase_order_items as order_items', function ($join): void {
                        $join->on('order_items.id', '=', 'receipt_items.purchase_order_item_id')
                            ->on('order_items.tenant_id', '=', 'receipt_items.tenant_id')
                            ->on('order_items.workspace_id', '=', 'receipt_items.workspace_id');
                    })
                    ->join('operations_products as products', function ($join): void {
                        $join->on('products.id', '=', 'order_items.product_id')
                            ->on('products.tenant_id', '=', 'order_items.tenant_id')
                            ->on('products.workspace_id', '=', 'order_items.workspace_id');
                    })
                    ->leftJoinSub($allocatedReturns, 'allocated_returns', function ($join): void {
                        $join->on('allocated_returns.tenant_id', '=', 'receipt_items.tenant_id')
                            ->on('allocated_returns.workspace_id', '=', 'receipt_items.workspace_id')
                            ->on('allocated_returns.purchase_receipt_item_id', '=', 'receipt_items.id');
                    })
                    ->leftJoinSub($legacyReturns, 'legacy_returns', function ($join): void {
                        $join->on('legacy_returns.tenant_id', '=', 'receipt_items.tenant_id')
                            ->on('legacy_returns.workspace_id', '=', 'receipt_items.workspace_id')
                            ->on('legacy_returns.purchase_order_id', '=', 'receipts.purchase_order_id')
                            ->on('legacy_returns.purchase_order_item_id', '=', 'receipt_items.purchase_order_item_id');
                    })
                    ->where('receipt_items.tenant_id', $tenant->getKey())
                    ->where('receipt_items.workspace_id', $workspace->getKey())
                    ->whereIn('receipt_items.receipt_id', $receiptIds)
                    ->get([
                        'receipt_items.id as purchase_receipt_item_id',
                        'receipt_items.receipt_id',
                        'receipt_items.purchase_order_item_id',
                        'receipt_items.quantity',
                        'products.id as product_id',
                        'products.name as product_name',
                        'allocated_returns.returned_quantity as allocated_returned_quantity',
                        'legacy_returns.returned_quantity as legacy_returned_quantity',
                        DB::raw('(SELECT COUNT(*) FROM operations_purchase_receipts AS scoped_receipts WHERE scoped_receipts.tenant_id = receipts.tenant_id AND scoped_receipts.workspace_id = receipts.workspace_id AND scoped_receipts.purchase_order_id = receipts.purchase_order_id) AS receipt_count'),
                        DB::raw('(SELECT COUNT(*) FROM operations_purchase_receipt_items AS same_receipt_items WHERE same_receipt_items.tenant_id = receipt_items.tenant_id AND same_receipt_items.workspace_id = receipt_items.workspace_id AND same_receipt_items.receipt_id = receipt_items.receipt_id AND same_receipt_items.purchase_order_item_id = receipt_items.purchase_order_item_id) AS receipt_item_count'),
                    ])
                    ->map(function (object $item): array {
                        $allocated = (string) ($item->allocated_returned_quantity ?? '0.0000');
                        $legacy = (string) ($item->legacy_returned_quantity ?? '0.0000');
                        $alreadyReturned = Decimal::add($allocated, $legacy);
                        $ambiguousLegacyHistory = Decimal::compare($legacy, '0') > 0
                            && ((int) $item->receipt_count > 1 || (int) $item->receipt_item_count > 1);
                        $remaining = $ambiguousLegacyHistory || Decimal::compare((string) $item->quantity, $alreadyReturned) <= 0
                            ? '0.0000'
                            : Decimal::subtract((string) $item->quantity, $alreadyReturned);

                        return [
                            'receipt_id' => (int) $item->receipt_id,
                            'purchaseReceiptItemId' => (int) $item->purchase_receipt_item_id,
                            'orderItemId' => (int) $item->purchase_order_item_id,
                            'productId' => (int) $item->product_id,
                            'productName' => (string) $item->product_name,
                            'quantity' => (string) $item->quantity,
                            'returnedQuantity' => $alreadyReturned,
                            'remainingQuantity' => $remaining,
                        ];
                    })
                    ->groupBy('receipt_id');

                $supplierPayables = $supplierPayables->map(static function (array $payable) use ($receiptItemsByReceipt): array {
                    return [
                        ...$payable,
                        'receiptItems' => $receiptItemsByReceipt->get((int) $payable['purchaseReceiptId'], collect())->values()->all(),
                    ];
                })->values();
            }
        }

        $discountApprovals = collect();
        $salesDiscountPolicy = null;
        if ($section === 'sales') {
            $discountApprovals = DB::table('operations_sales_order_discount_approvals as approvals')
                ->where('approvals.tenant_id', $tenant->getKey())
                ->where('approvals.workspace_id', $workspace->getKey())
                ->whereIn('approvals.sale_order_id', $orderIds)
                ->join('users as approvers', 'approvers.id', '=', 'approvals.approved_by')
                ->orderBy('approvals.sale_order_id')
                ->orderBy('approvals.approval_level')
                ->get([
                    'approvals.id',
                    'approvals.sale_order_id',
                    'approvals.approval_level',
                    'approvals.approved_by',
                    'approvals.approved_at',
                    'approvers.name as approver_name',
                    ...($canViewFinancials ? ['approvals.reason'] : []),
                ])
                ->groupBy('sale_order_id');

            if ($canViewFinancials) {
                $policy = DB::table('operations_sales_discount_policies')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->first();

                $salesDiscountPolicy = [
                    'configured' => $policy !== null,
                    'max_discount_percent' => $policy ? (string) $policy->max_discount_percent : '0.00',
                    'approval_level_1_threshold_percent' => $policy ? (string) $policy->approval_level_1_threshold_percent : '0.00',
                    'approval_level_2_threshold_percent' => $policy ? (string) $policy->approval_level_2_threshold_percent : '0.00',
                    'minimum_margin_percent' => $policy ? (string) $policy->minimum_margin_percent : '0.00',
                    'revision' => $policy ? (int) $policy->revision : 0,
                ];
            }
        }

        $shiftsQuery = $scope(DB::table('operations_cash_shifts'));
        if (! $canViewFinancials) {
            $shiftsQuery->whereRaw('1 = 0');
        } elseif ($allowedBranchIds !== null) {
            $shiftsQuery->whereIn('branch_id', $allowedBranchIds);
        }
        $shifts = $shiftsQuery->orderByDesc('id')->paginate(20)->withQueryString();
        $nowTimestamp = now()->getTimestamp();
        $shifts->getCollection()->transform(static function (object $shift) use ($nowTimestamp): object {
            $openedAt = strtotime((string) $shift->opened_at);
            $endedAt = $shift->closed_at !== null
                ? strtotime((string) $shift->closed_at)
                : $nowTimestamp;
            $shift->elapsed_seconds = max(0, $endedAt - $openedAt);

            return $shift;
        });

        $transfersQuery = DB::table('operations_inventory_transfers')
            ->where('operations_inventory_transfers.tenant_id', $tenant->id)
            ->where('operations_inventory_transfers.workspace_id', $workspace->id)
            ->join('operations_products', function ($join): void {
                $join->on('operations_products.id', '=', 'operations_inventory_transfers.product_id')
                    ->on('operations_products.tenant_id', '=', 'operations_inventory_transfers.tenant_id')
                    ->on('operations_products.workspace_id', '=', 'operations_inventory_transfers.workspace_id');
            })
            ->join('operations_warehouses as source_warehouses', function ($join): void {
                $join->on('source_warehouses.id', '=', 'operations_inventory_transfers.from_warehouse_id')
                    ->on('source_warehouses.tenant_id', '=', 'operations_inventory_transfers.tenant_id')
                    ->on('source_warehouses.workspace_id', '=', 'operations_inventory_transfers.workspace_id');
            })
            ->join('operations_warehouses as destination_warehouses', function ($join): void {
                $join->on('destination_warehouses.id', '=', 'operations_inventory_transfers.to_warehouse_id')
                    ->on('destination_warehouses.tenant_id', '=', 'operations_inventory_transfers.tenant_id')
                    ->on('destination_warehouses.workspace_id', '=', 'operations_inventory_transfers.workspace_id');
            })
            ->leftJoin('operations_units as entered_units', function ($join): void {
                $join->on('entered_units.id', '=', 'operations_inventory_transfers.entered_unit_id')
                    ->on('entered_units.tenant_id', '=', 'operations_inventory_transfers.tenant_id')
                    ->on('entered_units.workspace_id', '=', 'operations_inventory_transfers.workspace_id');
            })
            ->join('users', 'users.id', '=', 'operations_inventory_transfers.created_by')
            ->select(
                'operations_inventory_transfers.*',
                'entered_units.name as entered_unit_name',
                'entered_units.symbol as entered_unit_symbol',
                'operations_products.name as product_name',
                'operations_products.sku',
                'operations_products.unit as product_unit',
                'source_warehouses.name as source_warehouse_name',
                'destination_warehouses.name as destination_warehouse_name',
                'users.name as actor_name',
            );
        if ($allowedBranchIds !== null) {
            $transfersQuery->whereIn('operations_inventory_transfers.from_warehouse_id', $visibleWarehouseIds)
                ->whereIn('operations_inventory_transfers.to_warehouse_id', $visibleWarehouseIds);
        }
        $transfers = $transfersQuery->orderByDesc('operations_inventory_transfers.id')->paginate(20)->withQueryString();

        $stocktakesQuery = DB::table('operations_stocktakes')
            ->where('operations_stocktakes.tenant_id', $tenant->id)
            ->where('operations_stocktakes.workspace_id', $workspace->id)
            ->join('operations_warehouses', function ($join): void {
                $join->on('operations_warehouses.id', '=', 'operations_stocktakes.warehouse_id')
                    ->on('operations_warehouses.tenant_id', '=', 'operations_stocktakes.tenant_id')
                    ->on('operations_warehouses.workspace_id', '=', 'operations_stocktakes.workspace_id');
            })
            ->join('users', 'users.id', '=', 'operations_stocktakes.created_by')
            ->select(
                'operations_stocktakes.*',
                'operations_warehouses.name as warehouse_name',
                'users.name as actor_name',
            );
        if ($allowedBranchIds !== null) {
            $stocktakesQuery->whereIn('operations_stocktakes.warehouse_id', $visibleWarehouseIds);
        }
        $stocktakes = $stocktakesQuery->orderByDesc('operations_stocktakes.id')->paginate(20)->withQueryString();
        $stocktakeIds = collect($stocktakes->items())->pluck('id')->all();
        $stocktakeItems = DB::table('operations_stocktake_items')
            ->where('operations_stocktake_items.tenant_id', $tenant->id)
            ->where('operations_stocktake_items.workspace_id', $workspace->id)
            ->whereIn('operations_stocktake_items.stocktake_id', $stocktakeIds)
            ->join('operations_products', function ($join): void {
                $join->on('operations_products.id', '=', 'operations_stocktake_items.product_id')
                    ->on('operations_products.tenant_id', '=', 'operations_stocktake_items.tenant_id')
                    ->on('operations_products.workspace_id', '=', 'operations_stocktake_items.workspace_id');
            })
            ->leftJoin('operations_units as entered_units', function ($join): void {
                $join->on('entered_units.id', '=', 'operations_stocktake_items.entered_unit_id')
                    ->on('entered_units.tenant_id', '=', 'operations_stocktake_items.tenant_id')
                    ->on('entered_units.workspace_id', '=', 'operations_stocktake_items.workspace_id');
            })
            ->select(
                'operations_stocktake_items.*',
                'operations_products.name as product_name',
                'operations_products.sku',
                'operations_products.unit as product_unit',
                'operations_products.unit_id as product_unit_id',
                'entered_units.name as entered_unit_name',
                'entered_units.symbol as entered_unit_symbol',
            )
            ->orderBy('operations_stocktake_items.id')
            ->get();

        return [
            'workspace' => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'currency' => strtoupper((string) ($organization->currency ?? 'IRR')),
                'timezone' => (string) ($organization->timezone ?? 'Asia/Tehran'),
            ],
            'section' => $section,
            'partyKind' => $partyKind,
            'filters' => ['search' => $search, 'status' => $status],
            'canManage' => $canManageWorkspaceOperations,
            'canViewFinancials' => $canViewFinancials,
            'canManageFinancials' => $isWorkspaceWritable && $canManageFinancials,
            'canManageInventory' => $canManageInventory,
            'inventoryManageBranchIds' => $inventoryManageBranchIds->all(),
            'guideCounts' => $guideCounts,
            'records' => [
                'parties' => $parties, 'products' => $products, 'warehouses' => $warehouses,
                'balances' => $balances, 'traceabilityBalances' => $traceabilityBalances,
                'movements' => $movements, 'orders' => $orders, 'orderItems' => $orderItems,
                'discountApprovals' => $discountApprovals, 'salesDiscountPolicy' => $salesDiscountPolicy, 'shifts' => $shifts,
                'transfers' => $transfers, 'stocktakes' => $stocktakes, 'stocktakeItems' => $stocktakeItems,
                'categories' => $scope(DB::table('operations_categories'))->orderBy('name')->get(),
                'units' => $scope(DB::table('operations_units'))->orderBy('name')->get(),
                'unitConversions' => DB::table('operations_product_unit_conversions as conversions')
                    ->where('conversions.tenant_id', $tenant->getKey())
                    ->where('conversions.workspace_id', $workspace->getKey())
                    ->join('operations_products as products', function ($join): void {
                        $join->on('products.id', '=', 'conversions.product_id')
                            ->on('products.tenant_id', '=', 'conversions.tenant_id')
                            ->on('products.workspace_id', '=', 'conversions.workspace_id');
                    })
                    ->join('operations_units as source_units', function ($join): void {
                        $join->on('source_units.id', '=', 'conversions.from_unit_id')
                            ->on('source_units.tenant_id', '=', 'conversions.tenant_id')
                            ->on('source_units.workspace_id', '=', 'conversions.workspace_id');
                    })
                    ->join('operations_units as target_units', function ($join): void {
                        $join->on('target_units.id', '=', 'conversions.to_unit_id')
                            ->on('target_units.tenant_id', '=', 'conversions.tenant_id')
                            ->on('target_units.workspace_id', '=', 'conversions.workspace_id');
                    })
                    ->orderBy('products.name')
                    ->get([
                        'conversions.id', 'conversions.product_id', 'conversions.from_unit_id',
                        'conversions.to_unit_id', 'conversions.purpose', 'conversions.factor',
                        'conversions.status', 'products.name as product_name',
                        'source_units.name as from_unit_name', 'source_units.symbol as from_unit_symbol',
                        'target_units.name as to_unit_name', 'target_units.symbol as to_unit_symbol',
                    ]),
                'branches' => $scope(DB::table('branches'))
                    ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('id', $allowedBranchIds))
                    ->where('status', 'active')
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'supplierPayables' => $supplierPayables,
                'accounts' => $canViewFinancials
                    ? $scope(DB::table('financial_accounts'))
                        ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('branch_id', $allowedBranchIds))
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->get(['id', 'name', 'type', 'currency', 'branch_id'])
                    : collect(),
                'incomeCategories' => $canViewFinancials
                    ? $scope(DB::table('financial_categories'))->where('type', 'income')->where('is_active', true)->get(['id', 'name'])
                    : collect(),
                'expenseCategories' => $canViewFinancials
                    ? $scope(DB::table('financial_categories'))->where('type', 'expense')->where('is_active', true)->get(['id', 'name'])
                    : collect(),
            ],
        ];
    }

    public function storeParty(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data) {
            [$tenant, $workspace] = $this->partyContext($workspaceId, $actor, true);
            if (DB::table('operations_parties')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('name', trim($data['name']))->exists()) {
                throw ValidationException::withMessages(['name' => 'این طرف تجاری قبلاً در فضای کاری ثبت شده است.']);
            }
            $partyCode = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'workspace',
                'operations.party',
                'PTY',
                'operations_parties',
                'code',
            );
            $id = DB::table('operations_parties')->insertGetId([
                'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id,
                'code' => $partyCode,
                'name' => trim($data['name']), 'type' => $data['type'],
                'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null,
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.party.created', 'operations_party', $id, ['type' => $data['type']]);

            return $id;
        });
    }

    public function updateParty(int $workspaceId, int $partyId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $partyId, $actor, $data): void {
            [$tenant, $workspace] = $this->partyContext($workspaceId, $actor, true);
            $party = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $partyId)
                ->lockForUpdate()
                ->first();

            abort_unless($party, 404);

            $name = trim($data['name']);
            $code = (string) $party->code;
            $phone = array_key_exists('phone', $data) ? $data['phone'] : $party->phone;
            $email = array_key_exists('email', $data) ? $data['email'] : $party->email;
            $expectedRevision = (int) $data['expected_revision'];
            $idempotencyKey = trim((string) $data['idempotency_key']);

            $payload = [
                'actor_id' => (int) $actor->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'party_id' => $partyId,
                'expected_revision' => $expectedRevision,
                'name' => $name,
                'code' => $code,
                'type' => (string) $data['type'],
                'phone' => $phone,
                'email' => $email,
            ];
            $payloadHash = hash('sha256', json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
            ));

            $existingEvent = DB::table('operations_party_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if ((int) $existingEvent->party_id !== $partyId
                    || ! hash_equals((string) $existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای تغییر دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            $fromRevision = (int) ($party->revision ?? 1);
            if ($expectedRevision !== $fromRevision) {
                throw ValidationException::withMessages([
                    'expected_revision' => 'این طرف تجاری توسط کاربر دیگری تغییر کرده است. فهرست را تازه‌سازی و دوباره ویرایش کنید.',
                ]);
            }

            if (DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', '<>', $partyId)
                ->where('name', $name)
                ->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'این طرف تجاری قبلاً در فضای کاری ثبت شده است.',
                ]);
            }

            if ($code !== null && DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', '<>', $partyId)
                ->where('code', $code)
                ->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'این کد قبلاً برای طرف تجاری دیگری استفاده شده است.',
                ]);
            }

            $toRevision = $fromRevision + 1;
            $occurredAt = now();
            $changes = [
                'name' => $name,
                'code' => $code,
                'type' => $data['type'],
                'phone' => $phone,
                'email' => $email,
                'revision' => $toRevision,
                'updated_at' => $occurredAt,
            ];

            DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $partyId)
                ->where('revision', $fromRevision)
                ->update($changes);

            $changedFields = collect($changes)
                ->except(['updated_at', 'revision'])
                ->filter(fn (mixed $value, string $key): bool => (string) ($party->{$key} ?? '') !== (string) ($value ?? ''))
                ->keys()
                ->values()
                ->all();

            DB::table('operations_party_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'party_id' => $partyId,
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'party_updated',
                'from_revision' => $fromRevision,
                'to_revision' => $toRevision,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'metadata' => json_encode([
                    'changed_fields' => $changedFields,
                    'type_before' => $party->type,
                    'type_after' => $data['type'],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => $occurredAt,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ]);

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'operations.party.updated',
                'operations_party',
                $partyId,
                [
                    'changed_fields' => $changedFields,
                    'type_before' => $party->type,
                    'type_after' => $data['type'],
                    'from_revision' => $fromRevision,
                    'to_revision' => $toRevision,
                ],
            );
        });
    }

    public function setPartyStatus(int $workspaceId, int $partyId, User $actor, string $status): void
    {
        DB::transaction(function () use ($workspaceId, $partyId, $actor, $status): void {
            [$tenant, $workspace] = $this->partyContext($workspaceId, $actor, true);
            $party = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $partyId)
                ->lockForUpdate()
                ->first();

            abort_unless($party, 404);

            if ($party->status === $status) {
                return;
            }

            $fromRevision = (int) ($party->revision ?? 1);
            $toRevision = $fromRevision + 1;
            $occurredAt = now();
            DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $partyId)
                ->where('revision', $fromRevision)
                ->update([
                    'status' => $status,
                    'revision' => $toRevision,
                    'updated_at' => $occurredAt,
                ]);

            $idempotencyKey = 'party-status-'.$partyId.'-'.$toRevision;
            DB::table('operations_party_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'party_id' => $partyId,
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'party_status_changed',
                'from_revision' => $fromRevision,
                'to_revision' => $toRevision,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => hash('sha256', json_encode([
                    'party_id' => $partyId,
                    'from_revision' => $fromRevision,
                    'to_revision' => $toRevision,
                    'before' => $party->status,
                    'after' => $status,
                ], JSON_THROW_ON_ERROR)),
                'metadata' => json_encode([
                    'before' => $party->status,
                    'after' => $status,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => $occurredAt,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ]);

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'operations.party.status_changed',
                'operations_party',
                $partyId,
                [
                    'before' => $party->status,
                    'after' => $status,
                    'from_revision' => $fromRevision,
                    'to_revision' => $toRevision,
                ],
            );
        });
    }

    public function storeCategory(int $workspaceId, User $actor, string $name): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $name) {
            [$tenant, $workspace] = $this->context($workspaceId, $actor);
            if (DB::table('operations_categories')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('name', trim($name))->exists()) {
                throw ValidationException::withMessages(['name' => 'این دسته‌بندی قبلاً ثبت شده است.']);
            }
            $id = DB::table('operations_categories')->insertGetId(['tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'name' => trim($name), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.category.created', 'operations_category', $id);

            return $id;
        });
    }

    private function ensureStandardUnits(int $tenantId, int $workspaceId): void
    {
        $definitions = MeasurementUnitCatalog::defaults();
        $canonicalNames = array_map(
            static fn (array $definition): string => mb_strtolower(trim($definition['name'])),
            $definitions,
        );
        $seededCanonicalNames = DB::table('operations_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereIn(DB::raw('LOWER(TRIM(name))'), $canonicalNames)
            ->pluck('name')
            ->map(static fn ($name): string => mb_strtolower(trim((string) $name)))
            ->unique()
            ->count();
        $seededCodes = DB::table('operations_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereIn('code', array_column($definitions, 'code'))
            ->count();

        if ($seededCanonicalNames === count($definitions) && $seededCodes === count($definitions)) {
            return;
        }

        foreach ($definitions as $definition) {
            $aliases = MeasurementUnitCatalog::legacyNameAliases()[$definition['code']] ?? [];
            $existing = DB::table('operations_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($definition['name']))])
                ->orderBy('id')
                ->first();

            $values = [
                'category' => $definition['category'],
                'dimension' => $definition['dimension'],
                'symbol' => $definition['symbol'],
                'ucum_code' => $definition['ucum_code'],
                'description' => $definition['description'],
                'factor_to_base' => $definition['factor_to_base'],
                'is_system' => true,
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('operations_units')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $existing->id)
                    ->update([...$values, 'code' => $definition['code']]);
            } else {
                DB::table('operations_units')->insertOrIgnore([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'code' => $definition['code'],
                    'name' => $definition['name'],
                    ...$values,
                    'status' => 'active',
                    'created_at' => now(),
                ]);
            }

            // Keep historical alias IDs attached to their products, but archive
            // them after exposing one canonical Persian unit for new selections.
            foreach ($aliases as $alias) {
                DB::table('operations_units')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($alias))])
                    ->update([
                        'category' => $definition['category'],
                        'dimension' => $definition['dimension'],
                        'symbol' => null,
                        'ucum_code' => null,
                        'description' => 'واحد قدیمی هم‌معنی؛ برای ثبت جدید از واحد استاندارد استفاده کنید.',
                        'factor_to_base' => $definition['factor_to_base'],
                        'is_system' => true,
                        'status' => 'inactive',
                        'updated_at' => now(),
                    ]);
            }

            if (! DB::table('operations_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $definition['code'])
                ->exists()) {
                throw new \RuntimeException(
                    'Unable to seed standard unit '.$definition['code'].' for workspace '.$workspaceId.'.',
                );
            }
        }
    }

    private function validateUnitDefinition(int $tenantId, int $workspaceId, array $data, ?int $ignoreUnitId = null): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        $category = (string) ($data['category'] ?? 'custom');
        $symbol = trim((string) ($data['symbol'] ?? ''));
        $ucumCode = trim((string) ($data['ucum_code'] ?? ''));
        $factor = $data['factor_to_base'] ?? null;

        if ($name === '' || mb_strlen($name) > 32) {
            throw ValidationException::withMessages(['name' => 'عنوان واحد باید بین ۱ تا ۳۲ نویسه باشد.']);
        }

        if (! in_array($category, ['mass', 'count', 'packaging', 'volume', 'length', 'area', 'custom'], true)) {
            throw ValidationException::withMessages(['category' => 'دسته‌بندی واحد معتبر نیست.']);
        }

        if (in_array($category, ['mass', 'volume', 'length', 'area'], true)
            && ($factor === null || $factor === '' || ! is_numeric($factor) || (float) $factor <= 0)) {
            throw ValidationException::withMessages(['factor_to_base' => 'برای واحد فیزیکی، ضریب مثبت نسبت به واحد پایه الزامی است.']);
        }

        if (in_array($category, ['packaging', 'custom'], true) && $factor !== null && $factor !== '') {
            throw ValidationException::withMessages(['factor_to_base' => 'واحد بسته‌بندی یا محلی ضریب عمومی ندارد؛ ضریب باید به تفکیک محصول تعریف شود.']);
        }

        if ($factor !== null && $factor !== '' && (! is_numeric($factor) || (float) $factor <= 0)) {
            throw ValidationException::withMessages(['factor_to_base' => 'ضریب تبدیل باید عددی مثبت باشد.']);
        }

        $ucumDimensions = MeasurementUnitCatalog::ucumDimensions();
        if ($ucumCode !== '' && (! isset($ucumDimensions[$ucumCode]) || $ucumDimensions[$ucumCode] !== $category)) {
            throw ValidationException::withMessages(['ucum_code' => 'کد UCUM معتبر نیست یا با بُعد واحد تطابق ندارد؛ برای واحد محلی کد را خالی بگذارید.']);
        }

        if (DB::table('operations_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
            ->when($ignoreUnitId !== null, fn ($query) => $query->where('id', '!=', $ignoreUnitId))
            ->exists()) {
            throw ValidationException::withMessages(['name' => 'واحدی با همین عنوان قبلاً در این فضای کاری ثبت شده است.']);
        }

        if ($symbol !== '' && DB::table('operations_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('category', $category)
            ->whereRaw('LOWER(TRIM(symbol)) = ?', [mb_strtolower($symbol)])
            ->when($ignoreUnitId !== null, fn ($query) => $query->where('id', '!=', $ignoreUnitId))
            ->exists()) {
            throw ValidationException::withMessages(['symbol' => 'این نماد در دسته‌بندی انتخاب‌شده قبلاً استفاده شده است.']);
        }

        if ($ucumCode !== '' && DB::table('operations_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('ucum_code', $ucumCode)
            ->when($ignoreUnitId !== null, fn ($query) => $query->where('id', '!=', $ignoreUnitId))
            ->exists()) {
            throw ValidationException::withMessages(['ucum_code' => 'این کد UCUM قبلاً در این فضای کاری ثبت شده است.']);
        }

        return [
            'name' => $name,
            'category' => $category,
            'dimension' => $category,
            'symbol' => $symbol !== '' ? $symbol : null,
            'ucum_code' => $ucumCode !== '' ? $ucumCode : null,
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'factor_to_base' => filled($factor) ? Decimal::add((string) $factor, '0') : null,
        ];
    }

    public function storeUnit(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $this->ensureStandardUnits((int) $tenant->getKey(), (int) $workspace->getKey());

            $name = trim((string) ($data['name'] ?? ''));
            $legacyContract = ! array_key_exists('category', $data)
                && ! array_key_exists('symbol', $data)
                && ! array_key_exists('ucum_code', $data)
                && ! array_key_exists('factor_to_base', $data);

            if ($legacyContract) {
                $definition = MeasurementUnitCatalog::definitionForLegacyName($name);
                $canonicalName = $definition['name'] ?? $name;
                $lookupNames = $definition
                    ? array_map(
                        static fn (string $candidate): string => mb_strtolower(trim($candidate)),
                        MeasurementUnitCatalog::namesForDefinition($definition),
                    )
                    : [mb_strtolower(trim($canonicalName))];
                $existing = DB::table('operations_units')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn(DB::raw('LOWER(TRIM(name))'), $lookupNames)
                    ->where('status', 'active')
                    ->orderByRaw('CASE WHEN LOWER(TRIM(name)) = ? THEN 0 ELSE 1 END', [mb_strtolower(trim($canonicalName))])
                    ->orderBy('id')
                    ->first();
                if ($existing) {
                    return (int) $existing->id;
                }
            }

            $definition = $this->validateUnitDefinition(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $data,
            );

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'workspace',
                'operations.unit',
                'UNIT',
                'operations_units',
                'code',
            );

            $id = DB::table('operations_units')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => $code,
                ...$definition,
                'is_system' => false,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'operations.unit.created', 'operations_unit', $id, [
                'category' => $definition['category'],
                'dimension' => $definition['dimension'],
            ]);

            return $id;
        });
    }

    public function updateUnit(int $workspaceId, int $unitId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $unitId, $actor, $data): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor);
            $unit = DB::table('operations_units')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $unitId)
                ->lockForUpdate()
                ->first();
            abort_unless($unit, 404);

            if ((bool) ($unit->is_system ?? false)) {
                throw ValidationException::withMessages(['unit' => 'واحد استاندارد سیستم قابل ویرایش نیست.']);
            }

            $definition = $this->validateUnitDefinition(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $data,
                $unitId,
            );

            $isUsed = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('unit_id', $unitId)
                ->exists()
                || DB::table('operations_product_unit_conversions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where(function ($query) use ($unitId): void {
                        $query->where('from_unit_id', $unitId)->orWhere('to_unit_id', $unitId);
                    })
                    ->exists();

            foreach ([
                'operations_purchase_order_items',
                'operations_sales_order_items',
                'operations_purchase_receipt_items',
                'operations_inventory_movements',
                'operations_stocktake_items',
                'operations_inventory_transfers',
            ] as $snapshotTable) {
                if (DB::table($snapshotTable)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('entered_unit_id', $unitId)
                    ->exists()) {
                    $isUsed = true;
                    break;
                }
            }

            $meaningChanged = (string) $unit->name !== $definition['name']
                || (string) ($unit->category ?? 'custom') !== $definition['category']
                || (string) ($unit->symbol ?? '') !== (string) ($definition['symbol'] ?? '')
                || (string) ($unit->ucum_code ?? '') !== (string) ($definition['ucum_code'] ?? '')
                || (string) ($unit->factor_to_base ?? '') !== (string) ($definition['factor_to_base'] ?? '');

            if ($isUsed && $meaningChanged) {
                throw ValidationException::withMessages(['unit' => 'معنای واحد پس از استفاده ثابت می‌ماند؛ برای تغییر معنا واحد تازه‌ای ایجاد کنید.']);
            }

            DB::table('operations_units')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $unitId)
                ->update([...$definition, 'updated_at' => now()]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'operations.unit.updated', 'operations_unit', $unitId);
        });
    }

    public function storeProductUnitConversion(int $workspaceId, int $productId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $productId, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $productId)
                ->lockForUpdate()
                ->first();
            abort_unless($product, 404);

            $fromUnit = DB::table('operations_units')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $data['from_unit_id'])
                ->where('status', 'active')
                ->first();
            $toUnit = DB::table('operations_units')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $product->unit_id)
                ->first();

            if (! $fromUnit || ! $toUnit) {
                throw ValidationException::withMessages(['from_unit_id' => 'واحد مبدأ فعال و متعلق به همین فضای کاری انتخاب کنید.']);
            }
            if ((int) $fromUnit->id === (int) $toUnit->id) {
                throw ValidationException::withMessages(['from_unit_id' => 'واحد جایگزین نباید با واحد پایه موجودی یکسان باشد.']);
            }

            if ((string) $fromUnit->dimension === (string) $toUnit->dimension
                && $fromUnit->factor_to_base !== null
                && $toUnit->factor_to_base !== null) {
                throw ValidationException::withMessages(['factor' => 'برای واحدهای استاندارد هم‌بُعد ضریب محصولی تعریف نکنید؛ تبدیل به‌صورت خودکار انجام می‌شود.']);
            }

            $packageOrLocal = in_array((string) $fromUnit->dimension, ['packaging', 'custom'], true)
                || in_array((string) $toUnit->dimension, ['packaging', 'custom'], true);
            $unmappedCountUnit = (string) $fromUnit->dimension === 'count'
                && (string) $toUnit->dimension === 'count'
                && ($fromUnit->factor_to_base === null || $toUnit->factor_to_base === null);
            if (! $packageOrLocal && ! $unmappedCountUnit) {
                throw ValidationException::withMessages(['from_unit_id' => 'فقط بسته‌بندی، واحد محلی یا واحد شمارشی فاقد ضریب عمومی می‌تواند تبدیل اختصاصی محصول داشته باشد.']);
            }

            $purpose = (string) $data['purpose'];
            $factor = Decimal::add((string) $data['factor'], '0');
            if (Decimal::compare($factor, '0') <= 0) {
                throw ValidationException::withMessages(['factor' => 'ضریب تبدیل باید مثبت باشد.']);
            }

            $existing = DB::table('operations_product_unit_conversions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $productId)
                ->where('from_unit_id', (int) $fromUnit->id)
                ->where('purpose', $purpose)
                ->first();

            $values = [
                'to_unit_id' => (int) $toUnit->id,
                'factor' => $factor,
                'status' => 'active',
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('operations_product_unit_conversions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $existing->id)
                    ->update($values);
                $id = (int) $existing->id;
            } else {
                $id = (int) DB::table('operations_product_unit_conversions')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'from_unit_id' => (int) $fromUnit->id,
                    ...$values,
                    'purpose' => $purpose,
                    'created_at' => now(),
                ]);
            }

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'operations.unit_conversion.saved', 'operations_product_unit_conversion', $id, [
                'product_id' => $productId,
                'from_unit_id' => (int) $fromUnit->id,
                'to_unit_id' => (int) $toUnit->id,
                'purpose' => $purpose,
            ]);

            return $id;
        });
    }

    public function setUnitStatus(int $workspaceId, int $unitId, User $actor, string $status): void
    {
        DB::transaction(function () use ($workspaceId, $unitId, $actor, $status): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor);
            $unit = DB::table('operations_units')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('id', $unitId)->lockForUpdate()->first();
            abort_unless($unit, 404);
            if ((bool) ($unit->is_system ?? false) && $status !== (string) $unit->status) {
                throw ValidationException::withMessages([
                    'status' => 'واحدهای استاندارد سیستم همیشه فعال می‌مانند؛ برای محدودکردن استفاده، واحد سفارشی بسازید.',
                ]);
            }
            if ($status === (string) $unit->status) {
                return;
            }
            DB::table('operations_units')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)
                ->where('id', $unitId)->update(['status' => $status, 'updated_at' => now()]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.unit.status_changed', 'operations_unit', $unitId, [
                'before' => $unit->status,
                'after' => $status,
            ]);
        });
    }

    public function updateCategory(int $workspaceId, int $categoryId, User $actor, string $name): void
    {
        DB::transaction(function () use ($workspaceId, $categoryId, $actor, $name): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor);
            $category = DB::table('operations_categories')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('id', $categoryId)->lockForUpdate()->first();
            abort_unless($category, 404);
            $name = trim($name);
            if (DB::table('operations_categories')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)
                ->where('name', $name)->where('id', '!=', $categoryId)->exists()) {
                throw ValidationException::withMessages(['name' => 'این دسته‌بندی قبلاً ثبت شده است.']);
            }
            if ($name !== (string) $category->name
                && DB::table('operations_products')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('category_id', $categoryId)
                    ->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'نام دسته‌بندی پس از اتصال به کالاها ثابت می‌ماند تا گزارش‌های تاریخی تغییر نکنند.',
                ]);
            }
            DB::table('operations_categories')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)
                ->where('id', $categoryId)->update(['name' => $name, 'updated_at' => now()]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.category.updated', 'operations_category', $categoryId);
        });
    }

    public function setCategoryStatus(int $workspaceId, int $categoryId, User $actor, string $status): void
    {
        DB::transaction(function () use ($workspaceId, $categoryId, $actor, $status): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor);
            $category = DB::table('operations_categories')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('id', $categoryId)->lockForUpdate()->first();
            abort_unless($category, 404);
            DB::table('operations_categories')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)
                ->where('id', $categoryId)->update(['status' => $status, 'updated_at' => now()]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.category.status_changed', 'operations_category', $categoryId, [
                'before' => $category->status,
                'after' => $status,
            ]);
        });
    }

    private function resolveProductUnit(int $tenantId, int $workspaceId, array $data, ?int $existingUnitId = null): object
    {
        if (! empty($data['unit_id'])) {
            $unit = DB::table('operations_units')->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)->where('id', $data['unit_id'])
                ->when(
                    (int) $data['unit_id'] !== (int) $existingUnitId,
                    static fn ($query) => $query->where('status', 'active'),
                )->first();
            if (! $unit) {
                throw ValidationException::withMessages(['unit_id' => 'واحد فعال و متعلق به همین فضای کاری انتخاب کنید.']);
            }

            return $unit;
        }

        // Preserve the existing service contract for internal callers that
        // still supply a free-text unit while the UI uses the unit catalog.
        $legacyName = trim((string) ($data['unit'] ?? ''));
        if ($legacyName === '') {
            throw ValidationException::withMessages(['unit' => 'واحد اندازه‌گیری الزامی است.']);
        }
        if (mb_strlen($legacyName) > 32) {
            throw ValidationException::withMessages(['unit' => 'نام واحد اندازه‌گیری نمی‌تواند بیشتر از ۳۲ نویسه باشد.']);
        }

        $canonicalLegacyName = MeasurementUnitCatalog::canonicalNameForLegacyName($legacyName) ?? $legacyName;

        if ($existingUnitId !== null) {
            $existingUnit = DB::table('operations_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $existingUnitId)
                ->first();

            $existingCanonicalName = $existingUnit
                ? (MeasurementUnitCatalog::canonicalNameForLegacyName((string) $existingUnit->name) ?? (string) $existingUnit->name)
                : null;
            if ($existingUnit && $existingCanonicalName === $canonicalLegacyName) {
                return $existingUnit;
            }
        }

        $legacyDefinition = MeasurementUnitCatalog::definitionForLegacyName($legacyName);
        $legacyCandidates = $legacyDefinition
            ? array_map(
                static fn (string $candidate): string => mb_strtolower(trim($candidate)),
                MeasurementUnitCatalog::namesForDefinition($legacyDefinition),
            )
            : [mb_strtolower(trim($canonicalLegacyName))];

        $activeUnit = DB::table('operations_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereIn(DB::raw('LOWER(TRIM(name))'), $legacyCandidates)
            ->where('status', 'active')
            ->orderByRaw('CASE WHEN LOWER(TRIM(name)) = ? THEN 0 ELSE 1 END', [mb_strtolower(trim($canonicalLegacyName))])
            ->orderBy('id')
            ->first();

        if ($activeUnit) {
            return $activeUnit;
        }

        $legacyName = $canonicalLegacyName;
        $code = 'legacy-'.substr(hash('sha256', $legacyName), 0, 24);
        DB::table('operations_units')->insertOrIgnore([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'code' => $code,
            'name' => $legacyName,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unit = DB::table('operations_units')->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)->where('code', $code)->first();
        if (! $unit) {
            throw ValidationException::withMessages(['unit' => 'واحد اندازه‌گیری معتبر نیست.']);
        }

        return $unit;
    }

    public function storeProduct(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data) {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $idempotencyKey = $data['idempotency_key'] ?? null;
            if (
                ! is_string($idempotencyKey)
                || preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1
            ) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای ایجاد کالا معتبر نیست.',
                ]);
            }

            $existingEvent = DB::table('operations_product_catalog_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            $existingProduct = $existingEvent
                ? DB::table('operations_products')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $existingEvent->product_id)
                    ->first()
                : null;
            $existingEventMetadata = $existingEvent
                ? json_decode((string) $existingEvent->metadata, true)
                : null;
            $existingUnitId = $existingEvent && is_array($existingEventMetadata) && isset($existingEventMetadata['unit_id'])
                ? (int) $existingEventMetadata['unit_id']
                : ($existingProduct ? (int) ($existingProduct->unit_id ?? 0) : null);
            $existingUnit = $existingProduct && $existingUnitId
                ? DB::table('operations_units')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $existingUnitId)
                    ->first()
                : null;

            if ($existingEvent && ! $existingUnit) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'واحد ثبت‌شده برای درخواست قبلی پیدا نشد؛ از کلید جدید استفاده کنید.',
                ]);
            }
            if ($existingEvent && ! array_key_exists('unit_id', $data)) {
                $requestedUnit = trim((string) ($data['unit'] ?? ''));
                $requestedMeaning = MeasurementUnitCatalog::canonicalNameForLegacyName($requestedUnit) ?? $requestedUnit;
                $existingMeaning = MeasurementUnitCatalog::canonicalNameForLegacyName((string) $existingUnit->name)
                    ?? (string) $existingUnit->name;

                if ($requestedMeaning !== $existingMeaning) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای کالایی با واحد دیگری ثبت شده است.',
                    ]);
                }
            }

            $attributes = $data['attributes'] ?? [];
            if (! is_array($attributes) || count($attributes) > 20) {
                throw ValidationException::withMessages([
                    'attributes' => 'ویژگی‌های کالا معتبر نیستند.',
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
            ksort($attributes);

            $name = trim((string) $data['name']);
            if ($existingEvent && ! $existingProduct) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'رکورد اصلی درخواست قبلی پیدا نشد؛ از کلید جدید استفاده کنید.',
                ]);
            }

            if (empty($data['unit_id'])) {
                $legacyUnitName = trim((string) ($data['unit'] ?? ''));
                if ($legacyUnitName === '' || mb_strlen($legacyUnitName) > 32) {
                    throw ValidationException::withMessages([
                        'unit' => 'واحد اندازه‌گیری باید بین ۱ تا ۳۲ نویسه باشد.',
                    ]);
                }
            }

            // Only seed after basic product/unit validation so rejected payloads
            // do not mutate a workspace's catalogue as a side effect.
            $this->ensureStandardUnits((int) $tenant->getKey(), (int) $workspace->getKey());

            $unitRecord = $this->resolveProductUnit(
                $tenant->id,
                $workspace->id,
                $data,
                $existingUnitId,
            );
            $unit = trim((string) $unitRecord->name);
            $rawBarcode = trim((string) ($data['barcode'] ?? ''));
            $barcode = $rawBarcode !== ''
                ? BarcodeValue::assertProductIdentifier($rawBarcode, null, 'barcode')
                : '';
            $description = filled($data['description'] ?? null) ? trim((string) $data['description']) : null;
            $categoryId = isset($data['category_id']) ? (int) $data['category_id'] : null;
            $tracked = $data['type'] === 'product' && (bool) ($data['track_inventory'] ?? true);
            $trackingMode = $tracked ? (string) ($data['tracking_mode'] ?? 'none') : 'none';
            $requiresExpiryDate = $tracked && (bool) ($data['requires_expiry_date'] ?? false);
            if (! in_array($trackingMode, ['none', 'lot', 'serial'], true)) {
                throw ValidationException::withMessages(['tracking_mode' => 'روش رهگیری موجودی معتبر نیست.']);
            }
            if (! $tracked && ($trackingMode !== 'none' || $requiresExpiryDate)) {
                throw ValidationException::withMessages(['tracking_mode' => 'رهگیری بچ/سریال فقط برای کالای دارای کنترل موجودی فعال می‌شود.']);
            }
            if ($requiresExpiryDate && $trackingMode === 'none') {
                throw ValidationException::withMessages(['requires_expiry_date' => 'الزام تاریخ انقضا به روش رهگیری بچ یا سریال نیاز دارد.']);
            }

            $payload = [
                'actor_id' => $actor->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => $name,
                'type' => (string) $data['type'],
                'unit' => $unit,
                'barcode' => $barcode,
                'category_id' => $categoryId,
                'track_inventory' => $tracked,
                'attributes' => $attributes,
            ];
            // Preserve hashes written by the legacy service for retries which
            // still submit only the free-text unit contract.
            if (array_key_exists('unit_id', $data)) {
                $payload['unit_id'] = (int) $unitRecord->id;
            }
            if (array_key_exists('description', $data)) {
                $payload['description'] = $description;
            }
            if (array_key_exists('tracking_mode', $data)) {
                $payload['tracking_mode'] = $trackingMode;
            }
            if (array_key_exists('requires_expiry_date', $data)) {
                $payload['requires_expiry_date'] = $requiresExpiryDate;
            }
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای کالای دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existingEvent->product_id;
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
            if ($name === '' || $unit === '') {
                throw ValidationException::withMessages([
                    'product' => 'نام و واحد اندازه‌گیری الزامی هستند.',
                ]);
            }
            if ($categoryId !== null && ! DB::table('operations_categories')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('id', $categoryId)
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages(['category_id' => 'دسته‌بندی فعال و متعلق به همین فضای کاری انتخاب کنید.']);
            }
            if (DB::table('operations_products')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('sku', $sku)
                ->exists()) {
                throw ValidationException::withMessages([
                    'sku' => 'این کد کالا قبلاً در همین فضای کاری ثبت شده است.',
                ]);
            }

            if ($barcode !== '' && DB::table('operations_products')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('barcode', $barcode)
                ->exists()) {
                throw ValidationException::withMessages([
                    'barcode' => 'این بارکد قبلاً در همین فضای کاری ثبت شده است.',
                ]);
            }
            $id = (int) DB::table('operations_products')->insertGetId([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'category_id' => $categoryId,
                'sku' => $sku,
                'barcode' => $barcode !== '' ? $barcode : null,
                'name' => $name,
                'description' => $description,
                'type' => $data['type'],
                'unit' => $unit,
                'unit_id' => $unitRecord->id,
                'attributes' => json_encode($attributes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'track_inventory' => $tracked,
                'tracking_mode' => $trackingMode,
                'requires_expiry_date' => $requiresExpiryDate,
                'status' => 'active',
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($barcode !== '') {
                $this->productBarcodeRegistry->ensureLegacyPrimaryBarcode(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (object) ['id' => $id, 'barcode' => $barcode],
                    $actor,
                    $idempotencyKey,
                );
            }

            DB::table('operations_product_catalog_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $id,
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'product_created',
                'from_revision' => null,
                'to_revision' => 1,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'metadata' => json_encode([
                    'type' => $data['type'],
                    'track_inventory' => $tracked,
                    'tracking_mode' => $trackingMode,
                    'requires_expiry_date' => $requiresExpiryDate,
                    'unit_id' => (int) $unitRecord->id,
                    'barcode_present' => $barcode !== '',
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.product.created', 'operations_product', $id, [
                'type' => $data['type'],
                'track_inventory' => $tracked,
                'tracking_mode' => $trackingMode,
                'requires_expiry_date' => $requiresExpiryDate,
                'barcode_present' => $barcode !== '',
            ]);

            return $id;
        });
    }

    public function updateProduct(int $workspaceId, int $productId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $productId, $actor, $data): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $idempotencyKey = $data['idempotency_key'] ?? null;
            if (! is_string($idempotencyKey) || preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای ویرایش کالا معتبر نیست.']);
            }

            $attributes = $data['attributes'] ?? [];
            if (! is_array($attributes) || count($attributes) > 20) {
                throw ValidationException::withMessages(['attributes' => 'ویژگی‌های کالا معتبر نیستند.']);
            }
            foreach ($attributes as $attribute => $value) {
                if (! is_string($attribute) || trim($attribute) === '' || ! is_scalar($value)
                    || mb_strlen((string) $attribute) > 60 || mb_strlen((string) $value) > 100) {
                    throw ValidationException::withMessages(['attributes' => 'ویژگی‌ها باید کلید و مقدار معتبر داشته باشند.']);
                }
            }
            ksort($attributes);

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('id', $productId)
                ->lockForUpdate()
                ->first();
            abort_unless($product, 404);

            $existingEvent = DB::table('operations_product_catalog_events')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent && (int) $existingEvent->product_id !== $productId) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید برای کالای دیگری استفاده شده است.',
                ]);
            }

            $existingEventMetadata = $existingEvent
                ? json_decode((string) $existingEvent->metadata, true)
                : null;
            $replayUnitId = $existingEvent && is_array($existingEventMetadata) && isset($existingEventMetadata['unit_id'])
                ? (int) $existingEventMetadata['unit_id']
                : (int) ($product->unit_id ?? 0);

            if ($existingEvent && ! array_key_exists('unit_id', $data)) {
                $existingUnit = DB::table('operations_units')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('id', $replayUnitId)
                    ->first();

                if (! $existingUnit || trim((string) ($data['unit'] ?? '')) !== (string) $existingUnit->name) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای ویرایش کالایی با واحد دیگری ثبت شده است.',
                    ]);
                }
            }

            $unit = $this->resolveProductUnit($tenant->id, $workspace->id, $data, $replayUnitId);
            if (! $existingEvent
                && ! empty($data['category_id'])
                && (int) $data['category_id'] !== (int) ($product->category_id ?? 0)
                && ! DB::table('operations_categories')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('id', $data['category_id'])
                    ->where('status', 'active')
                    ->exists()) {
                throw ValidationException::withMessages(['category_id' => 'دسته‌بندی فعال و متعلق به همین فضای کاری انتخاب کنید.']);
            }

            $sku = (string) $product->sku;
            $name = trim((string) $data['name']);
            $rawBarcode = filled($data['barcode'] ?? null) ? trim((string) $data['barcode']) : null;
            $barcode = $rawBarcode !== null
                ? BarcodeValue::assertProductIdentifier($rawBarcode, null, 'barcode')
                : null;
            $description = filled($data['description'] ?? null) ? trim((string) $data['description']) : null;
            $tracked = $data['type'] === 'product' && (bool) ($data['track_inventory'] ?? true);
            $trackingMode = $tracked ? (string) ($data['tracking_mode'] ?? ($product->tracking_mode ?? 'none')) : 'none';
            $requiresExpiryDate = $tracked && (bool) ($data['requires_expiry_date'] ?? ($product->requires_expiry_date ?? false));
            if (! in_array($trackingMode, ['none', 'lot', 'serial'], true)) {
                throw ValidationException::withMessages(['tracking_mode' => 'روش رهگیری موجودی معتبر نیست.']);
            }
            if (! $tracked && ($trackingMode !== 'none' || $requiresExpiryDate)) {
                throw ValidationException::withMessages(['tracking_mode' => 'رهگیری بچ/سریال فقط برای کالای دارای کنترل موجودی فعال می‌شود.']);
            }
            if ($requiresExpiryDate && $trackingMode === 'none') {
                throw ValidationException::withMessages(['requires_expiry_date' => 'الزام تاریخ انقضا به روش رهگیری بچ یا سریال نیاز دارد.']);
            }
            $categoryId = isset($data['category_id']) ? (int) $data['category_id'] : null;
            $expectedRevision = isset($data['expected_revision'])
                ? (int) $data['expected_revision']
                : null;

            $payload = [
                'actor_id' => (int) $actor->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'product_id' => $productId,
                'name' => $name,
                'sku' => $sku,
                'type' => (string) $data['type'],
                'unit_id' => (int) $unit->id,
                'unit' => (string) $unit->name,
                'barcode' => $barcode,
                'description' => $description,
                'category_id' => $categoryId,
                'track_inventory' => $tracked,
                'attributes' => $attributes,
            ];
            if ($expectedRevision !== null) {
                $payload['expected_revision'] = $expectedRevision;
            }
            if (array_key_exists('tracking_mode', $data)) {
                $payload['tracking_mode'] = $trackingMode;
            }
            if (array_key_exists('requires_expiry_date', $data)) {
                $payload['requires_expiry_date'] = $requiresExpiryDate;
            }
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)
                    || (int) $existingEvent->product_id !== $productId) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای ویرایش دیگری استفاده شده است.']);
                }

                return;
            }

            if ($expectedRevision !== null && $expectedRevision !== (int) ($product->revision ?? 1)) {
                throw ValidationException::withMessages([
                    'expected_revision' => 'این کالا توسط کاربر دیگری تغییر کرده است. صفحه را تازه‌سازی و دوباره ویرایش کنید.',
                ]);
            }

            if ($name === '' || $sku === '') {
                throw ValidationException::withMessages(['product' => 'نام و کد کالا الزامی هستند.']);
            }

            $hasVariants = DB::table('operations_products')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('parent_product_id', $productId)
                ->exists();

            $hasHistory = $hasVariants
                || DB::table('operations_product_unit_conversions')
                    ->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)
                    ->where('product_id', $productId)->exists()
                || DB::table('operations_inventory_movements')
                    ->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)
                    ->where('product_id', $productId)->exists()
                || DB::table('operations_inventory_traceability_units')
                    ->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)
                    ->where('product_id', $productId)->exists()
                || DB::table('operations_stock_balances')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('product_id', $productId)->exists()
                || DB::table('operations_stocktake_items')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('product_id', $productId)->exists()
                || DB::table('branch_operation_transfer_items')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('product_id', $productId)->exists()
                || DB::table('operations_purchase_order_items')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('product_id', $productId)->exists()
                || DB::table('operations_sales_order_items')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('product_id', $productId)->exists()
                || DB::table('operations_price_list_items')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('product_id', $productId)->exists();

            if ($hasHistory && (
                $product->type !== $data['type']
                || (int) ($product->unit_id ?? 0) !== (int) $unit->id
                || (bool) $product->track_inventory !== $tracked
                || (string) ($product->tracking_mode ?? 'none') !== $trackingMode
                || (bool) ($product->requires_expiry_date ?? false) !== $requiresExpiryDate
            )) {
                throw ValidationException::withMessages([
                    'type' => 'نوع قلم، واحد و شیوه کنترل موجودی پس از ایجاد سابقه عملیاتی قابل تغییر نیست.',
                ]);
            }

            if ($hasHistory && ($product->sku !== $sku || $product->name !== $name)) {
                throw ValidationException::withMessages([
                    'name' => 'نام و SKU پس از استفاده در اسناد، قیمت‌نامه یا گردش موجودی ثابت می‌مانند تا تاریخچه تغییر نکند.',
                ]);
            }

            if ($hasHistory && (int) ($product->category_id ?? 0) !== (int) ($categoryId ?? 0)) {
                throw ValidationException::withMessages([
                    'category_id' => 'دسته‌بندی کالا پس از ثبت سابقه عملیاتی ثابت می‌ماند تا گزارش‌های تاریخی بازنویسی نشوند.',
                ]);
            }

            if (DB::table('operations_products')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('sku', $sku)
                ->where('id', '!=', $productId)->exists()) {
                throw ValidationException::withMessages(['sku' => 'این کد کالا قبلاً ثبت شده است.']);
            }
            if ($barcode !== null && DB::table('operations_products')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('barcode', $barcode)
                ->where('id', '!=', $productId)->exists()) {
                throw ValidationException::withMessages(['barcode' => 'این بارکد قبلاً در فضای کاری ثبت شده است.']);
            }

            $fromRevision = (int) ($product->revision ?? 1);
            $toRevision = $fromRevision + 1;

            DB::table('operations_products')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('id', $productId)
                ->update([
                    'category_id' => $categoryId,
                    'sku' => $sku,
                    'barcode' => $barcode,
                    'name' => $name,
                    'description' => $description,
                    'attributes' => json_encode($attributes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'type' => $data['type'],
                    'unit' => $unit->name,
                    'unit_id' => $unit->id,
                    'track_inventory' => $tracked,
                    'tracking_mode' => $trackingMode,
                    'requires_expiry_date' => $requiresExpiryDate,
                    'revision' => $toRevision,
                    'updated_at' => now(),
                ]);
            if ($barcode !== null && $barcode !== '') {
                $previousBarcode = (string) ($product->barcode ?? '');
                $product->barcode = $barcode;
                $this->productBarcodeRegistry->ensureLegacyPrimaryBarcode(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $product,
                    $actor,
                    $idempotencyKey,
                    $previousBarcode,
                );
            } else {
                $removedBarcode = $this->productBarcodeRegistry->deactivateLegacyPrimaryBarcode(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $productId,
                    (string) ($product->barcode ?? ''),
                    $actor,
                    $idempotencyKey,
                );
                if ($removedBarcode !== null) {
                    $this->audit(
                        $tenant->getKey(),
                        $workspace->getKey(),
                        $actor->getKey(),
                        'operations.product.barcode.removed',
                        'operations_product',
                        $productId,
                        [
                            'barcode_id' => $removedBarcode['barcode_id'],
                            'value_hash' => $removedBarcode['value_hash'],
                            'source' => $removedBarcode['source'],
                        ],
                    );
                }
            }

            DB::table('operations_product_catalog_events')->insert([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'product_id' => $productId,
                'actor_user_id' => $actor->id,
                'event_key' => 'product_updated',
                'from_revision' => $fromRevision,
                'to_revision' => $toRevision,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'metadata' => json_encode([
                    'unit_id' => (int) $unit->id,
                    'barcode_present' => $barcode !== null,
                    'has_description' => $description !== null,
                    'tracking_mode' => $trackingMode,
                    'requires_expiry_date' => $requiresExpiryDate,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.product.updated', 'operations_product', $productId, [
                'from_revision' => $fromRevision,
                'to_revision' => $toRevision,
                'barcode_present' => $barcode !== null,
                'tracking_mode' => $trackingMode,
                'requires_expiry_date' => $requiresExpiryDate,
            ]);
        });
    }

    public function setProductStatus(int $workspaceId, int $productId, User $actor, string $status): void
    {
        DB::transaction(function () use ($workspaceId, $productId, $actor, $status) {
            [$tenant, $workspace] = $this->context($workspaceId, $actor);
            $product = DB::table('operations_products')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $productId)->lockForUpdate()->first();
            abort_unless($product, 404);

            if ($product->status === $status) {
                return;
            }

            DB::table('operations_products')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $productId)->update(['status' => $status, 'updated_at' => now()]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.product.status_changed', 'operations_product', $productId, ['before' => $product->status, 'after' => $status]);
        });
    }

    public function storeWarehouse(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data) {
            $branchIds = ! empty($data['branch_id']) ? [(int) $data['branch_id']] : [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            if (! empty($data['branch_id']) && ! DB::table('branches')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $data['branch_id'])->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه انتخاب‌شده معتبر نیست.']);
            }
            $warehouseCode = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'workspace',
                'operations.warehouse',
                'WH',
                'operations_warehouses',
                'code',
            );
            if (DB::table('operations_warehouses')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('code', $warehouseCode)->exists()) {
                throw ValidationException::withMessages(['code' => 'کد انبار تکراری است.']);
            }
            $id = DB::table('operations_warehouses')->insertGetId([
                'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'branch_id' => $data['branch_id'] ?? null,
                'code' => $warehouseCode, 'name' => trim($data['name']), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.warehouse.created', 'operations_warehouse', $id, ['branch_id' => $data['branch_id'] ?? null]);

            return $id;
        });
    }

    private function hasPendingBranchTransferForWarehouse(
        int $tenantId,
        int $workspaceId,
        int $warehouseId,
        bool $includeCompleted = false,
    ): bool {
        $statuses = ['draft', 'requested', 'approved', 'in_transit', 'received'];
        if ($includeCompleted) {
            $statuses[] = 'completed';
        }

        return DB::table('branch_operation_transfers as transfers')
            ->leftJoin('branch_operation_transfer_items as items', function ($join): void {
                $join->on('items.transfer_id', '=', 'transfers.id')
                    ->on('items.tenant_id', '=', 'transfers.tenant_id')
                    ->on('items.workspace_id', '=', 'transfers.workspace_id');
            })
            ->where('transfers.tenant_id', $tenantId)
            ->where('transfers.workspace_id', $workspaceId)
            ->whereIn('transfers.status', $statuses)
            ->where(function ($query) use ($warehouseId): void {
                $query->where('transfers.transit_warehouse_id', $warehouseId)
                    ->orWhere('items.source_warehouse_id', $warehouseId)
                    ->orWhere('items.destination_warehouse_id', $warehouseId);
            })
            ->exists();
    }

    public function updateWarehouse(int $workspaceId, int $warehouseId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $warehouseId, $actor, $data): void {
            $tenant = $this->currentTenant->require();
            $candidateWarehouse = DB::table('operations_warehouses')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspaceId)->where('id', $warehouseId)->first();
            abort_unless($candidateWarehouse, 404);
            $branchIds = array_values(array_filter([
                $candidateWarehouse->branch_id === null ? null : (int) $candidateWarehouse->branch_id,
                empty($data['branch_id']) ? null : (int) $data['branch_id'],
            ]));
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $warehouse = DB::table('operations_warehouses')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('id', $warehouseId)->lockForUpdate()->first();
            abort_unless($warehouse, 404);

            if (! empty($data['branch_id']) && ! DB::table('branches')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('id', $data['branch_id'])->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه انتخاب‌شده معتبر نیست.']);
            }
            $code = (string) $warehouse->code;
            if (DB::table('operations_warehouses')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)
                ->where('code', $code)->where('id', '!=', $warehouseId)->exists()) {
                throw ValidationException::withMessages(['code' => 'کد انبار تکراری است.']);
            }

            $branchChanged = (int) ($warehouse->branch_id ?? 0) !== (int) ($data['branch_id'] ?? 0);
            if ($branchChanged) {
                $workspaceRole = DB::table('workspace_user')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('user_id', $actor->id)
                    ->where('status', 'active')
                    ->value('role');
                if (! $this->permissions->allows($workspaceRole, (in_array(DB::table('organizations')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->value('business_type'), ['retail', 'store', 'shop', 'market'], true) ? 'store' : 'operations').'.manage', (int) $workspace->getKey())) {
                    throw new AuthorizationException('تغییر محدوده سازمانی انبار فقط با مجوز مدیریت عملیات کل فضای کاری مجاز است.');
                }
            }

            $hasHistory = DB::table('operations_stock_balances')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('warehouse_id', $warehouseId)->exists()
                || DB::table('operations_inventory_movements')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('warehouse_id', $warehouseId)->exists()
                || DB::table('operations_purchase_orders')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('warehouse_id', $warehouseId)->exists()
                || DB::table('operations_sales_orders')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('warehouse_id', $warehouseId)->exists()
                || DB::table('operations_stocktakes')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('warehouse_id', $warehouseId)->exists()
                || $this->hasPendingBranchTransferForWarehouse(
                    $tenant->id,
                    $workspace->id,
                    $warehouseId,
                    includeCompleted: true,
                );

            if ($hasHistory && ($code !== $warehouse->code || trim($data['name']) !== $warehouse->name)) {
                throw ValidationException::withMessages([
                    'name' => 'نام و کد انبار پس از ثبت گردش یا سند ثابت می‌مانند تا تاریخچه محل تغییر نکند.',
                ]);
            }
            if ($branchChanged && $hasHistory) {
                throw ValidationException::withMessages(['branch_id' => 'پس از ثبت گردش یا سند، محل سازمانی انبار قابل تغییر نیست.']);
            }

            DB::table('operations_warehouses')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)
                ->where('id', $warehouseId)->update([
                    'code' => $code,
                    'name' => trim($data['name']),
                    'branch_id' => $data['branch_id'] ?? null,
                    'updated_at' => now(),
                ]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.warehouse.updated', 'operations_warehouse', $warehouseId, [
                'from_branch_id' => $warehouse->branch_id === null ? null : (int) $warehouse->branch_id,
                'to_branch_id' => isset($data['branch_id']) ? (int) $data['branch_id'] : null,
                'branch_changed' => $branchChanged,
            ]);
        });
    }

    public function setWarehouseStatus(int $workspaceId, int $warehouseId, User $actor, string $status): void
    {
        DB::transaction(function () use ($workspaceId, $warehouseId, $actor, $status): void {
            $tenant = $this->currentTenant->require();
            $candidateWarehouse = DB::table('operations_warehouses')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspaceId)->where('id', $warehouseId)->first();
            abort_unless($candidateWarehouse, 404);
            $branchIds = $candidateWarehouse->branch_id === null ? [] : [(int) $candidateWarehouse->branch_id];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $warehouse = DB::table('operations_warehouses')->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)->where('id', $warehouseId)->lockForUpdate()->first();
            abort_unless($warehouse, 404);

            if ($status === 'inactive') {
                $hasStock = DB::table('operations_stock_balances')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('warehouse_id', $warehouseId)
                    ->where(function ($query): void {
                        $query->where('quantity', '>', 0)->orWhere('reserved_quantity', '>', 0);
                    })->exists();
                if ($hasStock) {
                    throw ValidationException::withMessages(['status' => 'تا زمانی که موجودی مثبت در انبار باقی مانده باشد، امکان غیرفعال‌سازی وجود ندارد.']);
                }

                $hasPendingOrders = DB::table('operations_purchase_orders')->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)->where('warehouse_id', $warehouseId)
                    ->whereIn('status', ['draft', 'ordered', 'partially_received'])->exists()
                    || DB::table('operations_sales_orders')->where('tenant_id', $tenant->id)
                        ->where('workspace_id', $workspace->id)->where('warehouse_id', $warehouseId)
                        ->where('status', 'draft')->exists()
                    || $this->hasPendingBranchTransferForWarehouse($tenant->id, $workspace->id, $warehouseId)
                    || DB::table('restaurant_order_ingredient_reservations')
                        ->where('tenant_id', $tenant->id)
                        ->where('workspace_id', $workspace->id)
                        ->where('warehouse_id', $warehouseId)
                        ->where('status', 'reserved')
                        ->exists()
                    || DB::table('restaurant_inventory_settings')
                        ->where('tenant_id', $tenant->id)
                        ->where('workspace_id', $workspace->id)
                        ->where('warehouse_id', $warehouseId)
                        ->exists();
                if ($hasPendingOrders) {
                    throw ValidationException::withMessages(['status' => 'تا تعیین تکلیف اسناد باز یا انتقال‌های بین‌شعب، انبار قابل غیرفعال‌سازی نیست.']);
                }
            }

            DB::table('operations_warehouses')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)
                ->where('id', $warehouseId)->update(['status' => $status, 'updated_at' => now()]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.warehouse.status_changed', 'operations_warehouse', $warehouseId, [
                'branch_id' => $warehouse->branch_id === null ? null : (int) $warehouse->branch_id,
                'before' => $warehouse->status,
                'after' => $status,
            ]);
        });
    }

    public function reserveManufacturingStock(int $workspaceId, User $actor, int $productId, int $warehouseId, string $quantity): void
    {
        DB::transaction(function () use ($workspaceId, $actor, $productId, $warehouseId, $quantity): void {
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [$warehouseId]);
            if ($branchIds === null) {
                throw ValidationException::withMessages(['warehouse_id' => 'انبار انتخاب‌شده محدوده شعبه معتبری ندارد.']);
            }
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds, false, true);
            $product = DB::table('operations_products')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $productId)->where('type', 'product')->where('track_inventory', true)->where('status', 'active')->lockForUpdate()->first();
            $warehouse = DB::table('operations_warehouses')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $warehouseId)->where('status', 'active')->lockForUpdate()->first();
            if (! $product || ! $warehouse) {
                throw ValidationException::withMessages(['product_id' => 'کالا یا انبار فعال و معتبر نیست.']);
            }
            $balance = DB::table('operations_stock_balances')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $warehouseId)->where('product_id', $productId)->lockForUpdate()->first();
            if (! $balance) {
                throw ValidationException::withMessages(['quantity' => 'برای این کالا در انبار موجودی ثبت‌شده‌ای وجود ندارد.']);
            }
            $reserved = (string) ($balance->reserved_quantity ?? '0.0000');
            $available = Decimal::subtract((string) $balance->quantity, $reserved);
            if (Decimal::compare($available, $quantity) < 0) {
                throw ValidationException::withMessages(['quantity' => 'موجودی آزاد برای رزرو مواد کافی نیست.']);
            }
            DB::table('operations_stock_balances')->where('id', $balance->id)->update(['reserved_quantity' => Decimal::add($reserved, $quantity), 'updated_at' => now()]);
        });
    }

    public function releaseManufacturingStock(int $workspaceId, User $actor, int $productId, int $warehouseId, string $quantity): void
    {
        DB::transaction(function () use ($workspaceId, $actor, $productId, $warehouseId, $quantity): void {
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [$warehouseId], requireActive: false);
            if ($branchIds === null) {
                throw ValidationException::withMessages(['warehouse_id' => 'محدوده انبار برای آزادسازی معتبر نیست.']);
            }
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds, true, true);
            $balance = DB::table('operations_stock_balances')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $warehouseId)->where('product_id', $productId)->lockForUpdate()->first();
            if (! $balance || Decimal::compare((string) ($balance->reserved_quantity ?? '0.0000'), $quantity) < 0) {
                throw ValidationException::withMessages(['quantity' => 'رزرو مواد با مانده رزروشده انبار سازگار نیست.']);
            }
            DB::table('operations_stock_balances')->where('id', $balance->id)->update(['reserved_quantity' => Decimal::subtract((string) $balance->reserved_quantity, $quantity), 'updated_at' => now()]);
        });
    }

    public function consumeManufacturingStock(int $workspaceId, User $actor, int $productId, int $warehouseId, string $quantity, string $idempotencyKey, int $productionOrderId, string $reason): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $productId, $warehouseId, $quantity, $idempotencyKey, $productionOrderId, $reason): int {
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [$warehouseId]);
            if ($branchIds === null) {
                throw ValidationException::withMessages(['warehouse_id' => 'محدوده انبار معتبر نیست.']);
            }
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds, false, true);
            $balance = DB::table('operations_stock_balances')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $warehouseId)->where('product_id', $productId)->lockForUpdate()->first();
            if (! $balance || Decimal::compare((string) $balance->quantity, $quantity) < 0 || Decimal::compare((string) ($balance->reserved_quantity ?? '0.0000'), $quantity) < 0) {
                throw ValidationException::withMessages(['quantity' => 'موجودی فیزیکی یا رزروشده برای مصرف کافی نیست.']);
            }
            if ($balance->average_unit_cost === null || $balance->valuation_currency === null
                || Decimal::compare((string) $balance->average_unit_cost, '0') <= 0) {
                throw ValidationException::withMessages(['quantity' => 'بهای مثبت و معتبر موجودی این کالا مشخص نیست؛ پیش از مصرف تولید، ارزش‌گذاری افتتاحیه یا دریافت خرید معتبر ثبت کنید.']);
            }
            DB::table('operations_stock_balances')->where('id', $balance->id)->update(['reserved_quantity' => Decimal::subtract((string) $balance->reserved_quantity, $quantity), 'updated_at' => now()]);
            $this->applyStock(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
                $warehouseId,
                '-'.$quantity,
                $idempotencyKey,
                (int) $actor->getKey(),
                'manufacturing_consumption',
                'manufacturing_order',
                $productionOrderId,
                $reason,
                allowTraceabilityReconciliation: true,
            );
            $movementId = (int) DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->value('id');

            app(InventoryTraceabilityService::class)->allocateOutboundMovementByFefo(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
                $warehouseId,
                $movementId,
                $actor,
                'manufacturing_consumption',
            );

            return $movementId;
        });
    }

    public function receiveManufacturingStock(
        int $workspaceId,
        User $actor,
        int $productId,
        int $warehouseId,
        string $quantity,
        string $unitCost,
        string $currency,
        string $idempotencyKey,
        int $productionOrderId,
        string $reason,
        array $traceability = [],
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $actor,
            $productId,
            $warehouseId,
            $quantity,
            $unitCost,
            $currency,
            $idempotencyKey,
            $productionOrderId,
            $reason,
            $traceability,
        ): int {
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [$warehouseId]);
            if ($branchIds === null) {
                throw ValidationException::withMessages(['warehouse_id' => 'محدوده انبار معتبر نیست.']);
            }
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds, false, true);
            if ($traceability === [] && app(InventoryTraceabilityService::class)->hasProductTraceabilityHistory(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
            )) {
                throw ValidationException::withMessages([
                    'traceability' => 'این انبار برای محصول تولیدی موجودی بچ/سریال دارد؛ رسید تولید جدید نیز باید شناسه‌های ردیابی کامل داشته باشد.',
                ]);
            }

            $this->applyStock(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
                $warehouseId,
                $quantity,
                $idempotencyKey,
                (int) $actor->getKey(),
                'manufacturing_output',
                'manufacturing_order',
                $productionOrderId,
                $reason,
                $unitCost,
                $currency,
                allowTraceabilityInflow: $traceability !== [],
            );

            $movementId = (int) DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->value('id');

            if ($traceability !== []) {
                app(InventoryTraceabilityService::class)->attachManufacturingOutput(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $productId,
                    $movementId,
                    $productionOrderId,
                    $actor,
                    $traceability,
                );
            }

            return $movementId;
        });
    }

    /**
     * Reverse a finished-good receipt only while it is still the latest valued
     * stock movement for that product/warehouse. This prevents a reversal from
     * silently removing stock that has since been sold, transferred or consumed.
     * The caller's transaction also posts the opposite WIP journal.
     */
    public function reverseManufacturingOutputStock(
        int $workspaceId,
        User $actor,
        int $outputId,
        string $quantity,
        string $idempotencyKey,
        string $reason,
    ): int {
        return DB::transaction(function () use ($workspaceId, $actor, $outputId, $quantity, $idempotencyKey, $reason): int {
            $tenant = $this->currentTenant->require();
            $output = DB::table('manufacturing_production_outputs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $outputId)
                ->lockForUpdate()
                ->first();

            if (! $output) {
                abort(404);
            }

            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $output->production_order_id)
                ->lockForUpdate()
                ->first(['branch_id', 'status', 'product_id', 'warehouse_id']);

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $output->warehouse_id)
                ->where('status', 'active')
                ->first(['branch_id']);

            $movement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $output->inventory_movement_id)
                ->where('type', 'manufacturing_output')
                ->where('reference_type', 'manufacturing_order')
                ->where('reference_id', $output->production_order_id)
                ->lockForUpdate()
                ->first();

            $sourceWipEntry = DB::table('manufacturing_wip_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('production_order_id', $output->production_order_id)
                ->where('source_type', 'production_output')
                ->where('source_id', $outputId)
                ->where('entry_type', 'credit')
                ->first(['created_by', 'quantity', 'unit_cost', 'amount', 'currency']);

            if (! $order || ! $warehouse || ! $sourceWipEntry
                || (int) ($warehouse->branch_id ?? 0) !== (int) ($order->branch_id ?? 0)
                || ! $movement
                || (int) $output->created_by !== (int) $sourceWipEntry->created_by
                || (int) $movement->created_by !== (int) $sourceWipEntry->created_by
                || Decimal::compare((string) $sourceWipEntry->quantity, (string) $output->quantity) !== 0
                || Decimal::compare((string) $sourceWipEntry->unit_cost, (string) $movement->unit_cost) !== 0
                || Decimal::compare((string) $sourceWipEntry->amount, (string) $movement->total_cost) !== 0
                || strtoupper((string) $sourceWipEntry->currency) !== strtoupper((string) $movement->valuation_currency)
                || (int) $output->product_id !== (int) $order->product_id
                || (int) $output->warehouse_id !== (int) $order->warehouse_id
                || (int) $movement->product_id !== (int) $output->product_id
                || (int) $movement->warehouse_id !== (int) $output->warehouse_id
                || Decimal::compare((string) $movement->quantity, (string) $output->quantity) !== 0
                || $movement->unit_cost === null
                || $movement->total_cost === null
                || $movement->valuation_currency === null
                || Decimal::compare((string) $movement->unit_cost, '0') <= 0
                || Decimal::compare((string) $movement->total_cost, '0') <= 0) {
                throw ValidationException::withMessages([
                    'wip' => 'رسید اصلی محصول کامل یا دارای مبنای بهای قابل‌اعتماد نیست.',
                ]);
            }

            if (! in_array($order->status, ['in_progress', 'paused'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'برگشت خروجی فقط پیش از تکمیل یا لغو سفارش تولید مجاز است.',
                ]);
            }

            $branchIds = $this->branchIdsForWarehouses($workspaceId, [(int) $output->warehouse_id]);
            if ($branchIds === null) {
                throw ValidationException::withMessages(['warehouse_id' => 'محدوده شعبه انبار برای برگشت معتبر نیست.']);
            }

            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds, false, true);
            $this->assertFinanceWritePermission($workspaceId, $actor);
            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                (string) DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('user_id', $actor->getKey())
                    ->where('status', 'active')
                    ->value('role'),
                $order->branch_id === null ? null : (int) $order->branch_id,
                true,
            );

            if (Decimal::compare($quantity, '0') <= 0
                || Decimal::compare($quantity, (string) $output->quantity) > 0) {
                throw ValidationException::withMessages(['quantity' => 'مقدار برگشت باید مثبت و از مقدار خروجی اصلی بیشتر نباشد.']);
            }

            $reversalAmount = Decimal::multiply($quantity, (string) $movement->unit_cost);
            $existingMovement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first(['id', 'type', 'reference_type', 'reference_id', 'product_id', 'warehouse_id', 'quantity', 'unit_cost', 'total_cost', 'valuation_currency', 'created_by']);

            if ($existingMovement) {
                if ($existingMovement->type !== 'manufacturing_output_reversal'
                    || $existingMovement->reference_type !== 'manufacturing_output_reversal'
                    || (int) $existingMovement->reference_id !== $outputId
                    || (int) $existingMovement->product_id !== (int) $output->product_id
                    || (int) $existingMovement->warehouse_id !== (int) $output->warehouse_id
                    || (int) $existingMovement->created_by !== (int) $actor->getKey()
                    || Decimal::compare((string) $existingMovement->quantity, '-'.$quantity) !== 0
                    || Decimal::compare((string) $existingMovement->unit_cost, (string) $movement->unit_cost) !== 0
                    || Decimal::compare((string) $existingMovement->total_cost, $reversalAmount) !== 0
                    || strtoupper((string) $existingMovement->valuation_currency) !== strtoupper((string) $movement->valuation_currency)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه قبلاً برای برگشت دیگری استفاده شده است.']);
                }

                app(InventoryTraceabilityService::class)->restoreManufacturingOutputReversal(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $outputId,
                    (int) $movement->id,
                    (int) $existingMovement->id,
                    $actor,
                );

                return (int) $existingMovement->id;
            }

            $priorReversals = DB::table('manufacturing_wip_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('source_type', 'production_output')
                ->where('source_id', $outputId)
                ->lockForUpdate()
                ->get(['quantity']);

            $alreadyReversed = '0.0000';
            foreach ($priorReversals as $reversal) {
                $alreadyReversed = Decimal::add($alreadyReversed, (string) $reversal->quantity);
            }

            $remainingOutput = Decimal::subtract((string) $output->quantity, $alreadyReversed);
            if (Decimal::compare($quantity, $remainingOutput) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'مقدار برگشت از بخش باقی‌مانده این رسید بیشتر است.',
                ]);
            }

            // Lock the stock balance before checking later movements. All stock
            // writers serialize on this row; the subsequent locking read sees the
            // latest committed movements even after waiting under REPEATABLE READ.
            $balance = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('warehouse_id', $output->warehouse_id)
                ->where('product_id', $output->product_id)
                ->lockForUpdate()
                ->first();

            $laterMovementQuery = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('warehouse_id', $output->warehouse_id)
                ->where('product_id', $output->product_id)
                ->where('id', '>', $movement->id)
                ->where('quantity', '<>', '0.0000')
                ->where(function ($query) use ($outputId): void {
                    $query->where('type', '<>', 'manufacturing_output_reversal')
                        ->orWhere('reference_type', '<>', 'manufacturing_output_reversal')
                        ->orWhere('reference_id', '<>', $outputId);
                });

            $laterMovement = $laterMovementQuery
                ->orderBy('id')
                ->lockForUpdate()
                ->first(['id']);

            if ($laterMovement) {
                throw ValidationException::withMessages([
                    'quantity' => 'پس از این رسید، گردش دیگری روی کالای انبار ثبت شده است؛ برگشت خودکار برای حفظ میانگین موزون مجاز نیست.',
                ]);
            }

            if (! $balance
                || $balance->average_unit_cost === null
                || strtoupper((string) $balance->valuation_currency) !== strtoupper((string) $movement->valuation_currency)
                || Decimal::compare((string) $balance->quantity, $quantity) < 0
                || Decimal::compare(
                    Decimal::subtract((string) $balance->quantity, (string) ($balance->reserved_quantity ?? '0.0000')),
                    $quantity,
                ) < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'موجودی آزاد و ارزش‌گذاری فعلی برای برگشت کامل این خروجی کافی یا معتبر نیست.',
                ]);
            }

            $currentValue = Decimal::multiply((string) $balance->quantity, (string) $balance->average_unit_cost);
            if (Decimal::compare($reversalAmount, $currentValue) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'ارزش خروجی اصلی از ارزش فعلی موجودی بیشتر است؛ برگشت خودکار متوقف شد.',
                ]);
            }

            $nextQuantity = Decimal::subtract((string) $balance->quantity, $quantity);
            $remainingValue = Decimal::subtract($currentValue, $reversalAmount);
            $nextAverageCost = null;

            if (Decimal::compare($nextQuantity, '0') === 0) {
                if (Decimal::compare($remainingValue, '0') !== 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'پس از برگشت، مانده ارزش موجودی صفر نمی‌شود؛ تطبیق دستی لازم است.',
                    ]);
                }
            } else {
                $nextAverageCost = Decimal::divide($remainingValue, $nextQuantity);
                if (Decimal::compare(
                    Decimal::multiply($nextAverageCost, $nextQuantity),
                    $remainingValue,
                ) !== 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'بهای برگشتی با دقت چهار رقم اعشار قابل تطبیق نیست.',
                    ]);
                }
            }

            DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $balance->id)
                ->update([
                    'quantity' => $nextQuantity,
                    'average_unit_cost' => $nextAverageCost,
                    'valuation_currency' => Decimal::compare($nextQuantity, '0') === 0 ? null : $movement->valuation_currency,
                    'updated_at' => now(),
                ]);

            $reversalMovementId = (int) DB::table('operations_inventory_movements')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $output->warehouse_id,
                'product_id' => $output->product_id,
                'type' => 'manufacturing_output_reversal',
                'reason' => $reason,
                'quantity' => '-'.$quantity,
                'reference_type' => 'manufacturing_output_reversal',
                'reference_id' => $outputId,
                'unit_cost' => $movement->unit_cost,
                'total_cost' => $reversalAmount,
                'valuation_currency' => $movement->valuation_currency,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            app(InventoryTraceabilityService::class)->restoreManufacturingOutputReversal(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $outputId,
                (int) $movement->id,
                $reversalMovementId,
                $actor,
            );

            return $reversalMovementId;
        });
    }

    /**
     * Restore a material issue only when it is still the latest stock movement
     * for the source product/warehouse. The restored quantity is reserved again
     * because the source WIP reversal also reopens the exact reservation slices.
     */
    public function reverseManufacturingIssueStock(
        int $workspaceId,
        User $actor,
        int $issueId,
        string $quantity,
        string $idempotencyKey,
        string $reason,
    ): int {
        return DB::transaction(function () use ($workspaceId, $actor, $issueId, $quantity, $idempotencyKey, $reason): int {
            $tenant = $this->currentTenant->require();
            $issue = DB::table('manufacturing_material_issues')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $issueId)
                ->lockForUpdate()
                ->first();

            if (! $issue) {
                abort(404);
            }

            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $issue->production_order_id)
                ->lockForUpdate()
                ->first(['branch_id', 'status', 'warehouse_id']);

            $orderMaterial = DB::table('manufacturing_production_order_materials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('production_order_id', $issue->production_order_id)
                ->where('id', $issue->order_material_id)
                ->first(['product_id', 'warehouse_id']);

            $movement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $issue->inventory_movement_id)
                ->where('type', 'manufacturing_consumption')
                ->where('reference_type', 'manufacturing_order')
                ->where('reference_id', $issue->production_order_id)
                ->lockForUpdate()
                ->first();

            $sourceWipEntry = DB::table('manufacturing_wip_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('production_order_id', $issue->production_order_id)
                ->where('source_type', 'material_issue')
                ->where('source_id', $issueId)
                ->where('entry_type', 'debit')
                ->first(['created_by', 'quantity', 'unit_cost', 'amount', 'currency']);

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $issue->warehouse_id)
                ->where('status', 'active')
                ->first(['branch_id']);

            if (! $order || ! $orderMaterial || ! $movement || ! $warehouse || ! $sourceWipEntry
                || (int) $warehouse->branch_id !== (int) $order->branch_id
                || (int) $orderMaterial->product_id !== (int) $issue->product_id
                || (int) $orderMaterial->warehouse_id !== (int) $issue->warehouse_id
                || (int) $movement->product_id !== (int) $issue->product_id
                || (int) $movement->warehouse_id !== (int) $issue->warehouse_id
                || (int) $issue->created_by !== (int) $sourceWipEntry->created_by
                || (int) $movement->created_by !== (int) $sourceWipEntry->created_by
                || Decimal::compare((string) $sourceWipEntry->quantity, (string) $issue->quantity) !== 0
                || Decimal::compare((string) $sourceWipEntry->unit_cost, (string) $movement->unit_cost) !== 0
                || Decimal::compare((string) $sourceWipEntry->amount, (string) $movement->total_cost) !== 0
                || strtoupper((string) $sourceWipEntry->currency) !== strtoupper((string) $movement->valuation_currency)
                || ! $issue->allocation_history_complete
                || $movement->unit_cost === null
                || $movement->total_cost === null
                || $movement->valuation_currency === null
                || Decimal::compare((string) $movement->quantity, '-'.(string) $issue->quantity) !== 0
                || Decimal::compare((string) $movement->unit_cost, '0') <= 0
                || Decimal::compare((string) $movement->total_cost, '0') <= 0) {
                throw ValidationException::withMessages([
                    'wip' => 'مصرف مواد فاقد تاریخچه تخصیص کامل یا حرکت موجودی قابل اتکا است؛ برگشت خودکار مجاز نیست.',
                ]);
            }

            if (! in_array($order->status, ['in_progress', 'paused'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'برگشت مصرف مواد فقط پیش از تکمیل یا لغو سفارش تولید مجاز است.',
                ]);
            }

            $branchIds = $this->branchIdsForWarehouses($workspaceId, [(int) $issue->warehouse_id]);
            if ($branchIds === null) {
                throw ValidationException::withMessages(['warehouse_id' => 'محدوده شعبه انبار برای برگشت معتبر نیست.']);
            }

            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds, false, true);
            $this->assertFinanceWritePermission($workspaceId, $actor);
            $role = (string) DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->value('role');
            $this->assertBranchAccess(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                $role,
                $order->branch_id === null ? null : (int) $order->branch_id,
                true,
            );

            if (Decimal::compare($quantity, (string) $issue->quantity) !== 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'برگشت مصرف مواد فعلاً فقط به‌صورت کامل و مطابق سند اصلی مجاز است.',
                ]);
            }

            $allocations = DB::table('manufacturing_material_issue_reservation_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('material_issue_id', $issueId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['reservation_id', 'quantity', 'scrap_quantity']);

            if ($allocations->isEmpty()) {
                throw ValidationException::withMessages([
                    'reservation' => 'برای این مصرف، تخصیص تغییرناپذیر رزروها ثبت نشده است.',
                ]);
            }

            $allocatedQuantity = '0.0000';
            $allocatedScrap = '0.0000';
            foreach ($allocations as $allocation) {
                $allocatedQuantity = Decimal::add($allocatedQuantity, (string) $allocation->quantity);
                $allocatedScrap = Decimal::add($allocatedScrap, (string) $allocation->scrap_quantity);
            }

            if (Decimal::compare($allocatedQuantity, (string) $issue->quantity) !== 0
                || Decimal::compare($allocatedScrap, (string) $issue->scrap_quantity) !== 0) {
                throw ValidationException::withMessages([
                    'reservation' => 'جمع تخصیص رزرو و ضایعات با سند مصرف اصلی برابر نیست.',
                ]);
            }

            $reversalAmount = (string) $movement->total_cost;
            $existingMovement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first(['id', 'type', 'reference_type', 'reference_id', 'product_id', 'warehouse_id', 'quantity', 'unit_cost', 'total_cost', 'valuation_currency', 'created_by']);

            if ($existingMovement) {
                if ($existingMovement->type !== 'manufacturing_consumption_reversal'
                    || $existingMovement->reference_type !== 'manufacturing_material_issue_reversal'
                    || (int) $existingMovement->reference_id !== $issueId
                    || (int) $existingMovement->product_id !== (int) $issue->product_id
                    || (int) $existingMovement->warehouse_id !== (int) $issue->warehouse_id
                    || (int) $existingMovement->created_by !== (int) $actor->getKey()
                    || Decimal::compare((string) $existingMovement->quantity, (string) $quantity) !== 0
                    || Decimal::compare((string) $existingMovement->unit_cost, (string) $movement->unit_cost) !== 0
                    || Decimal::compare((string) $existingMovement->total_cost, $reversalAmount) !== 0
                    || strtoupper((string) $existingMovement->valuation_currency) !== strtoupper((string) $movement->valuation_currency)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه قبلاً برای برگشت دیگری استفاده شده است.']);
                }

                app(InventoryTraceabilityService::class)->mirrorReversalAllocations(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $issue->product_id,
                    (int) $issue->warehouse_id,
                    (int) $movement->id,
                    (int) $existingMovement->id,
                    $actor,
                    'manufacturing_consumption',
                    'manufacturing_consumption_reversal',
                    'manufacturing_material_issue_reversal',
                    $issueId,
                );

                return (int) $existingMovement->id;
            }

            $alreadyReversed = DB::table('manufacturing_wip_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('source_type', 'material_issue')
                ->where('source_id', $issueId)
                ->exists();

            if ($alreadyReversed) {
                throw ValidationException::withMessages([
                    'quantity' => 'این سند مصرف مواد قبلاً به‌طور کامل برگشت خورده است.',
                ]);
            }

            // Lock the stock balance before checking later movements. All stock
            // writers serialize on this row; the subsequent locking read sees the
            // latest committed movements even after waiting under REPEATABLE READ.
            $balance = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('warehouse_id', $issue->warehouse_id)
                ->where('product_id', $issue->product_id)
                ->lockForUpdate()
                ->first();

            $laterMovementQuery = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('warehouse_id', $issue->warehouse_id)
                ->where('product_id', $issue->product_id)
                ->where('id', '>', $movement->id)
                ->where('quantity', '<>', '0.0000');

            $laterMovement = $laterMovementQuery
                ->orderBy('id')
                ->lockForUpdate()
                ->first(['id']);

            if ($laterMovement) {
                throw ValidationException::withMessages([
                    'quantity' => 'پس از مصرف اصلی، گردش دیگری روی کالای انبار ثبت شده است؛ برگشت خودکار برای حفظ میانگین موزون مجاز نیست.',
                ]);
            }

            if (! $balance
                || Decimal::compare((string) $balance->reserved_quantity, '0') < 0
                || Decimal::compare((string) $balance->quantity, '0') < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'موجودی فعلی انبار برای برگشت مصرف قابل اتکا نیست.',
                ]);
            }

            if (Decimal::compare((string) $balance->quantity, '0') === 0) {
                if (Decimal::compare((string) ($balance->reserved_quantity ?? '0.0000'), '0') !== 0
                    || $balance->average_unit_cost !== null
                    || $balance->valuation_currency !== null) {
                    throw ValidationException::withMessages([
                        'amount' => 'وضعیت ارزش‌گذاری موجودی صفر با سند مصرف اصلی سازگار نیست.',
                    ]);
                }
            } elseif ($balance->average_unit_cost === null
                || Decimal::compare((string) $balance->average_unit_cost, (string) $movement->unit_cost) !== 0
                || strtoupper((string) $balance->valuation_currency) !== strtoupper((string) $movement->valuation_currency)) {
                throw ValidationException::withMessages([
                    'amount' => 'میانگین موزون فعلی با بهای مصرف اصلی یکسان نیست؛ برگشت خودکار متوقف شد.',
                ]);
            }

            $nextQuantity = Decimal::add((string) $balance->quantity, $quantity);
            $nextReserved = Decimal::add((string) ($balance->reserved_quantity ?? '0.0000'), $quantity);
            if (Decimal::compare($nextReserved, $nextQuantity) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'رزروهای موجود پس از بازگردانی این مصرف از موجودی فیزیکی بیشتر می‌شوند.',
                ]);
            }

            DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $balance->id)
                ->update([
                    'quantity' => $nextQuantity,
                    'reserved_quantity' => $nextReserved,
                    'average_unit_cost' => $movement->unit_cost,
                    'valuation_currency' => $movement->valuation_currency,
                    'updated_at' => now(),
                ]);

            $reversalMovementId = (int) DB::table('operations_inventory_movements')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $issue->warehouse_id,
                'product_id' => $issue->product_id,
                'type' => 'manufacturing_consumption_reversal',
                'reason' => $reason,
                'quantity' => $quantity,
                'reference_type' => 'manufacturing_material_issue_reversal',
                'reference_id' => $issueId,
                'unit_cost' => $movement->unit_cost,
                'total_cost' => $reversalAmount,
                'valuation_currency' => $movement->valuation_currency,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            app(InventoryTraceabilityService::class)->mirrorReversalAllocations(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $issue->product_id,
                (int) $issue->warehouse_id,
                (int) $movement->id,
                $reversalMovementId,
                $actor,
                'manufacturing_consumption',
                'manufacturing_consumption_reversal',
                'manufacturing_material_issue_reversal',
                $issueId,
            );

            return $reversalMovementId;
        });
    }

    /**
     * Reserve recipe ingredients for a restaurant order using the shared
     * stock balances. The caller must wrap order creation in the same DB
     * transaction so order, recipe snapshot and stock holds commit atomically.
     *
     * @param  list<array{order_item_id:int,menu_item_id:int,recipe_id:int,product_id:int,quantity:string,unit_snapshot:string}>  $items
     * @return list<array{id:int,productId:int,quantity:string,status:string}>
     */
    public function reserveRestaurantOrderIngredients(
        int $workspaceId,
        int $branchId,
        int $orderId,
        int $warehouseId,
        User $actor,
        array $items,
        string $requestKey,
    ): array {
        return DB::transaction(function () use ($workspaceId, $branchId, $orderId, $warehouseId, $actor, $items, $requestKey): array {
            $this->assertRestaurantInventoryRequestKey($requestKey);
            $tenant = $this->currentTenant->require();
            $order = DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('branch_id', $branchId)
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();
            abort_unless($order, 404);

            [$tenant, $workspace] = $this->context(
                $workspaceId,
                $actor,
                true,
                [$branchId],
                false,
                false,
                true,
            );

            if (! in_array($order->status, ['submitted', 'confirmed', 'preparing', 'ready'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'رزرو مواد اولیه فقط برای سفارش فعال مجاز است.',
                ]);
            }

            $normalized = [];
            foreach ($items as $item) {
                $orderItemId = (int) ($item['order_item_id'] ?? 0);
                $menuItemId = (int) ($item['menu_item_id'] ?? 0);
                $recipeId = (int) ($item['recipe_id'] ?? 0);
                $productId = (int) ($item['product_id'] ?? 0);
                $unit = trim((string) ($item['unit_snapshot'] ?? ''));

                try {
                    $quantity = Decimal::add(trim((string) ($item['quantity'] ?? '')), '0');
                } catch (\InvalidArgumentException) {
                    throw ValidationException::withMessages([
                        'items' => 'مقدار مواد اولیه باید عدد معتبر با حداکثر چهار رقم اعشار باشد.',
                    ]);
                }

                if (
                    $orderItemId < 1 || $menuItemId < 1 || $recipeId < 1 || $productId < 1
                    || $unit === '' || mb_strlen($unit) > 32
                    || Decimal::compare($quantity, '0') <= 0
                ) {
                    throw ValidationException::withMessages([
                        'items' => 'یکی از ردیف‌های رزرو مواد اولیه معتبر نیست.',
                    ]);
                }

                $normalized[] = [
                    'order_item_id' => $orderItemId,
                    'menu_item_id' => $menuItemId,
                    'recipe_id' => $recipeId,
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'unit_snapshot' => $unit,
                ];
            }

            if ($normalized === []) {
                return [];
            }

            usort($normalized, static fn (array $left, array $right): int => [$left['product_id'], $left['order_item_id']] <=> [$right['product_id'], $right['order_item_id']]
            );

            $orderItems = DB::table('restaurant_order_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('order_id', $orderId)
                ->whereIn('id', array_column($normalized, 'order_item_id'))
                ->lockForUpdate()
                ->get(['id', 'menu_item_id'])
                ->keyBy('id');

            if ($orderItems->count() !== count(array_unique(array_column($normalized, 'order_item_id')))) {
                throw ValidationException::withMessages([
                    'items' => 'ردیف سفارش برای رزرو مواد اولیه معتبر نیست.',
                ]);
            }

            foreach ($normalized as $item) {
                $orderItem = $orderItems->get($item['order_item_id']);
                if (! $orderItem || (int) $orderItem->menu_item_id !== $item['menu_item_id']) {
                    throw ValidationException::withMessages([
                        'items' => 'اتصال ردیف سفارش به دستور ساخت مواد اولیه معتبر نیست.',
                    ]);
                }
            }

            $warehouseCandidate = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $warehouseId)
                ->where('branch_id', $branchId)
                ->where('status', 'active')
                ->first(['id']);
            if (! $warehouseCandidate) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'انبار فعال متصل به این شعبه برای رزرو مواد اولیه پیدا نشد.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'branch_id' => $branchId,
                'order_id' => $orderId,
                'warehouse_id' => $warehouseId,
                'actor_id' => (int) $actor->getKey(),
                'items' => $normalized,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $priorEvents = DB::table('restaurant_order_ingredient_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('request_key', $requestKey)
                ->where('event_key', 'reserved')
                ->lockForUpdate()
                ->get();

            if ($priorEvents->isNotEmpty()) {
                if (! hash_equals((string) $priorEvents->first()->request_payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای رزرو مواد اولیه دیگری استفاده شده است.',
                    ]);
                }

                return DB::table('restaurant_order_ingredient_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('order_id', $orderId)
                    ->orderBy('product_id')
                    ->orderBy('order_item_id')
                    ->get(['id', 'product_id', 'required_quantity', 'status'])
                    ->map(fn (object $row): array => [
                        'id' => (int) $row->id,
                        'productId' => (int) $row->product_id,
                        'quantity' => (string) $row->required_quantity,
                        'status' => (string) $row->status,
                    ])->values()->all();
            }

            if (DB::table('restaurant_order_ingredient_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('order_id', $orderId)
                ->exists()) {
                throw ValidationException::withMessages([
                    'order' => 'برای این سفارش قبلاً رزرو مواد اولیه ثبت شده است.',
                ]);
            }

            $productIds = array_values(array_unique(array_column($normalized, 'product_id')));
            sort($productIds);
            $products = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages([
                    'items' => 'یک یا چند ماده اولیه خارج از فضای کاری هستند.',
                ]);
            }

            foreach ($normalized as $item) {
                $product = $products->get($item['product_id']);
                if (
                    ! $product
                    || $product->status !== 'active'
                    || $product->type !== 'product'
                    || ! (bool) $product->track_inventory
                    || (string) $product->unit !== $item['unit_snapshot']
                ) {
                    throw ValidationException::withMessages([
                        'items' => 'ماده اولیه باید کالای فعال، قابل ردیابی و دارای واحد یکسان با دستور ساخت باشد.',
                    ]);
                }
            }

            // Use the shared inventory lock order: product -> warehouse -> balance.
            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $warehouseId)
                ->where('branch_id', $branchId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'انبار در زمان رزرو غیرفعال یا از شعبه جدا شده است.',
                ]);
            }

            $totals = [];
            foreach ($normalized as $item) {
                $productId = $item['product_id'];
                $totals[$productId] = Decimal::add($totals[$productId] ?? '0.0000', $item['quantity']);
            }

            $balances = [];
            foreach ($totals as $productId => $quantity) {
                $balance = DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->first();

                if (! $balance) {
                    DB::table('operations_stock_balances')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'warehouse_id' => $warehouseId,
                        'product_id' => $productId,
                        'quantity' => '0.0000',
                        'reserved_quantity' => '0.0000',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $balance = DB::table('operations_stock_balances')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('warehouse_id', $warehouseId)
                        ->where('product_id', $productId)
                        ->lockForUpdate()
                        ->first();
                }

                $available = Decimal::subtract((string) $balance->quantity, (string) ($balance->reserved_quantity ?? '0.0000'));
                if (Decimal::compare($available, $quantity) < 0) {
                    throw ValidationException::withMessages([
                        'stock' => 'موجودی آزاد برای تهیه کامل این سفارش کافی نیست.',
                    ]);
                }

                $balances[$productId] = $balance;
            }

            foreach ($totals as $productId => $quantity) {
                $balance = $balances[$productId];
                DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $balance->id)
                    ->update([
                        'reserved_quantity' => Decimal::add((string) ($balance->reserved_quantity ?? '0.0000'), $quantity),
                        'updated_at' => now(),
                    ]);
            }

            $records = [];
            foreach ($normalized as $item) {
                $lineKey = hash('sha256', $requestKey.'|'.$item['order_item_id'].'|'.$item['product_id']);
                $lineHash = hash('sha256', json_encode([
                    'request_hash' => $payloadHash,
                    'line' => $item,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

                $reservationId = (int) DB::table('restaurant_order_ingredient_reservations')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $branchId,
                    'order_id' => $orderId,
                    'order_item_id' => $item['order_item_id'],
                    'menu_item_id' => $item['menu_item_id'],
                    'recipe_id' => $item['recipe_id'],
                    'warehouse_id' => $warehouseId,
                    'product_id' => $item['product_id'],
                    'required_quantity' => $item['quantity'],
                    'unit_snapshot' => $item['unit_snapshot'],
                    'status' => 'reserved',
                    'idempotency_key' => $lineKey,
                    'payload_hash' => $lineHash,
                    'created_by' => $actor->getKey(),
                    'released_at' => null,
                    'consumed_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $eventIdempotencyKey = hash('sha256', 'restaurant-ingredient-reserved:'.$requestKey.':'.$reservationId);
                DB::table('restaurant_order_ingredient_reservation_events')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'reservation_id' => $reservationId,
                    'actor_user_id' => $actor->getKey(),
                    'from_status' => null,
                    'to_status' => 'reserved',
                    'event_key' => 'reserved',
                    'request_key' => $requestKey,
                    'request_payload_hash' => $payloadHash,
                    'idempotency_key' => $eventIdempotencyKey,
                    'payload_hash' => $lineHash,
                    'occurred_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $records[] = [
                    'id' => $reservationId,
                    'productId' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'status' => 'reserved',
                ];
            }

            return $records;
        });
    }

    public function releaseRestaurantOrderIngredients(
        int $workspaceId,
        int $branchId,
        int $orderId,
        User $actor,
        string $requestKey,
    ): void {
        $this->transitionRestaurantOrderIngredients(
            $workspaceId,
            $branchId,
            $orderId,
            $actor,
            $requestKey,
            'released',
        );
    }

    public function consumeRestaurantOrderIngredients(
        int $workspaceId,
        int $branchId,
        int $orderId,
        User $actor,
        string $requestKey,
    ): void {
        $this->transitionRestaurantOrderIngredients(
            $workspaceId,
            $branchId,
            $orderId,
            $actor,
            $requestKey,
            'consumed',
        );
    }

    private function transitionRestaurantOrderIngredients(
        int $workspaceId,
        int $branchId,
        int $orderId,
        User $actor,
        string $requestKey,
        string $nextStatus,
    ): void {
        if (! in_array($nextStatus, ['released', 'consumed'], true)) {
            throw new \InvalidArgumentException('Unsupported restaurant stock reservation transition.');
        }

        DB::transaction(function () use ($workspaceId, $branchId, $orderId, $actor, $requestKey, $nextStatus): void {
            $this->assertRestaurantInventoryRequestKey($requestKey);
            $tenant = $this->currentTenant->require();
            $order = DB::table('restaurant_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('branch_id', $branchId)
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();
            abort_unless($order, 404);

            [$tenant, $workspace] = $this->context(
                $workspaceId,
                $actor,
                true,
                [$branchId],
                $nextStatus === 'released',
                false,
                true,
            );

            $requestPayloadHash = hash('sha256', json_encode([
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'branch_id' => $branchId,
                'order_id' => $orderId,
                'actor_id' => (int) $actor->getKey(),
                'action' => $nextStatus,
            ], JSON_THROW_ON_ERROR));

            $priorEvent = DB::table('restaurant_order_ingredient_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('request_key', $requestKey)
                ->where('event_key', $nextStatus)
                ->lockForUpdate()
                ->first();

            if ($priorEvent) {
                if (! hash_equals((string) $priorEvent->request_payload_hash, $requestPayloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای عملیات دیگری روی رزرو مواد اولیه استفاده شده است.',
                    ]);
                }

                return;
            }

            $reservations = DB::table('restaurant_order_ingredient_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branchId)
                ->where('order_id', $orderId)
                ->where('status', 'reserved')
                ->orderBy('product_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($reservations->isEmpty()) {
                return;
            }

            $productIds = $reservations->pluck('product_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();
            $products = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $warehouseIds = $reservations->pluck('warehouse_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();
            $warehouses = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $warehouseIds)
                ->where('branch_id', $branchId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($reservations as $reservation) {
                $product = $products->get($reservation->product_id);
                $warehouse = $warehouses->get($reservation->warehouse_id);
                if (! $product || ! $warehouse || $product->type !== 'product' || ! (bool) $product->track_inventory) {
                    throw ValidationException::withMessages([
                        'stock' => 'کالا یا انبار رزروشده برای تکمیل سفارش معتبر نیست.',
                    ]);
                }

                $balance = DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('warehouse_id', $reservation->warehouse_id)
                    ->where('product_id', $reservation->product_id)
                    ->lockForUpdate()
                    ->first();

                $quantity = (string) $reservation->required_quantity;
                if (
                    ! $balance
                    || Decimal::compare((string) ($balance->reserved_quantity ?? '0.0000'), $quantity) < 0
                    || ($nextStatus === 'consumed' && Decimal::compare((string) $balance->quantity, $quantity) < 0)
                ) {
                    throw ValidationException::withMessages([
                        'stock' => 'مانده فیزیکی یا رزروشده انبار با سفارش رستوران سازگار نیست.',
                    ]);
                }

                DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $balance->id)
                    ->update([
                        'reserved_quantity' => Decimal::subtract((string) $balance->reserved_quantity, $quantity),
                        'updated_at' => now(),
                    ]);

                if ($nextStatus === 'consumed') {
                    $movementKey = hash('sha256', 'restaurant-consumption:'.$requestKey.':'.$reservation->id);
                    $this->applyStock(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $reservation->product_id,
                        (int) $reservation->warehouse_id,
                        '-'.$quantity,
                        $movementKey,
                        (int) $actor->getKey(),
                        'restaurant_consumption',
                        'restaurant_order',
                        $orderId,
                        'مصرف مواد اولیه سفارش رستوران #'.$orderId,
                        allowTraceabilityReconciliation: true,
                    );
                    $movementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('idempotency_key', $movementKey)
                        ->value('id');

                    app(InventoryTraceabilityService::class)->allocateOutboundMovementByFefo(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $reservation->product_id,
                        (int) $reservation->warehouse_id,
                        $movementId,
                        $actor,
                        'restaurant_consumption',
                    );
                }

                DB::table('restaurant_order_ingredient_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $reservation->id)
                    ->update([
                        'status' => $nextStatus,
                        'released_at' => $nextStatus === 'released' ? now() : null,
                        'consumed_at' => $nextStatus === 'consumed' ? now() : null,
                        'updated_at' => now(),
                    ]);

                $eventPayloadHash = hash('sha256', json_encode([
                    'reservation_id' => (int) $reservation->id,
                    'order_id' => $orderId,
                    'product_id' => (int) $reservation->product_id,
                    'quantity' => $quantity,
                    'action' => $nextStatus,
                ], JSON_THROW_ON_ERROR));

                DB::table('restaurant_order_ingredient_reservation_events')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'reservation_id' => $reservation->id,
                    'actor_user_id' => $actor->getKey(),
                    'from_status' => 'reserved',
                    'to_status' => $nextStatus,
                    'event_key' => $nextStatus,
                    'request_key' => $requestKey,
                    'request_payload_hash' => $requestPayloadHash,
                    'idempotency_key' => hash('sha256', 'restaurant-ingredient-'.$nextStatus.':'.$requestKey.':'.$reservation->id),
                    'payload_hash' => $eventPayloadHash,
                    'occurred_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    private function assertRestaurantInventoryRequestKey(string $key): void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $key) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای گردش مواد اولیه معتبر نیست.',
            ]);
        }
    }

    private function applyStock(int $tenantId, int $workspaceId, int $productId, int $warehouseId, string $delta, string $key, int $actorId, string $type, ?string $referenceType = null, ?int $referenceId = null, ?string $reason = null, ?string $unitCost = null, ?string $currency = null, ?string $enteredQuantity = null, ?int $enteredUnitId = null, ?string $conversionFactor = null, bool $allowTraceabilityReconciliation = false, bool $allowTraceabilityInflow = false): void
    {
        if (DB::table('operations_inventory_movements')->where('tenant_id', $tenantId)->where('workspace_id', $workspaceId)->where('idempotency_key', $key)->exists()) {
            throw ValidationException::withMessages(['idempotency_key' => 'این درخواست قبلاً ثبت شده است.']);
        }
        // Deactivation blocks new stock activity, but it must not prevent
        // completion of an accepted purchase or a return against a historical sale.
        $allowInactiveProduct = in_array($type, [
            'restaurant_consumption',
            'purchase_receipt',
            'purchase_return',
            'sale_return',
            // A transfer accepted before catalog deactivation must still finish.
            'branch_transfer_out',
            'branch_transfer_in_transit',
            'branch_transfer_out_transit',
            'branch_transfer_received',
        ], true);

        $productQuery = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $productId);

        if (! $allowInactiveProduct) {
            $productQuery->where('status', 'active');
        }

        $product = $productQuery->lockForUpdate()->first();
        $warehouse = DB::table('operations_warehouses')->where('tenant_id', $tenantId)->where('workspace_id', $workspaceId)->where('id', $warehouseId)->where('status', 'active')->lockForUpdate()->first();
        if (! $product || ! $warehouse) {
            throw ValidationException::withMessages(['items' => 'کالا یا انبار معتبر نیست.']);
        }
        if (! $product->track_inventory) {
            throw ValidationException::withMessages(['product_id' => 'برای خدمت بدون موجودی امکان گردش انبار وجود ندارد.']);
        }
        if (Decimal::compare($delta, '0') > 0
            && ! $allowTraceabilityInflow
            && app(InventoryTraceabilityService::class)->hasProductTraceabilityHistory(
                $tenantId,
                $workspaceId,
                $productId,
            )) {
            throw ValidationException::withMessages([
                'quantity' => 'این انبار سابقه بچ/سریال دارد؛ ورود بدون شناسه‌های ردیابی یا گردش انتقال متناظر مجاز نیست.',
            ]);
        }

        if (Decimal::compare($delta, '0') < 0
            && ! $allowTraceabilityReconciliation
            && ! in_array($type, ['transfer_out', 'branch_transfer_out', 'branch_transfer_out_transit'], true)
            && app(InventoryTraceabilityService::class)->hasProductTraceabilityHistory(
                $tenantId,
                $workspaceId,
                $productId,
            )) {
            throw ValidationException::withMessages([
                'quantity' => 'این انبار سابقه بچ/سریال دارد؛ خروج بدون تخصیص دقیق شناسه‌های ردیابی مجاز نیست.',
            ]);
        }

        $balance = DB::table('operations_stock_balances')->where('tenant_id', $tenantId)->where('workspace_id', $workspaceId)->where('product_id', $productId)->where('warehouse_id', $warehouseId)->lockForUpdate()->first();
        if (! $balance) {
            DB::table('operations_stock_balances')->insert(['tenant_id' => $tenantId, 'workspace_id' => $workspaceId, 'product_id' => $productId, 'warehouse_id' => $warehouseId, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $balance = DB::table('operations_stock_balances')->where('tenant_id', $tenantId)->where('workspace_id', $workspaceId)->where('product_id', $productId)->where('warehouse_id', $warehouseId)->lockForUpdate()->first();
        }
        $next = Decimal::add((string) $balance->quantity, $delta);
        $reserved = (string) ($balance->reserved_quantity ?? '0.0000');
        if (Decimal::compare($next, '0') < 0) {
            throw ValidationException::withMessages(['quantity' => 'موجودی انبار نمی‌تواند منفی شود.']);
        }
        if (Decimal::compare($next, $reserved) < 0) {
            throw ValidationException::withMessages(['quantity' => 'مقدار خروجی از موجودی آزاد پس از کسر رزروها بیشتر است.']);
        }
        $movementUnitCost = null;
        $movementTotalCost = null;
        $movementCurrency = null;
        $averageUnitCost = $balance->average_unit_cost !== null ? (string) $balance->average_unit_cost : null;
        $valuationCurrency = $balance->valuation_currency !== null ? (string) $balance->valuation_currency : null;

        if (Decimal::compare($delta, '0') > 0) {
            if ($unitCost !== null && $currency !== null) {
                $currency = strtoupper(trim($currency));
                if (! preg_match('/^[A-Z]{3}$/', $currency) || Decimal::compare($unitCost, '0') < 0) {
                    throw ValidationException::withMessages(['unit_cost' => 'بهای واحد یا ارز ارزش‌گذاری معتبر نیست.']);
                }
                if (Decimal::compare((string) $balance->quantity, '0') > 0) {
                    if ($averageUnitCost === null || $valuationCurrency !== $currency) {
                        throw ValidationException::withMessages(['unit_cost' => 'موجودی قبلی فاقد بهای معتبر یا دارای ارز متفاوت است؛ ابتدا ارزش‌گذاری افتتاحیه انجام دهید.']);
                    }
                    $oldValue = Decimal::multiply((string) $balance->quantity, $averageUnitCost);
                    $incomingValue = Decimal::multiply($delta, $unitCost);
                    $averageUnitCost = Decimal::divide(Decimal::add($oldValue, $incomingValue), $next);
                } else {
                    $averageUnitCost = $unitCost;
                }
                $valuationCurrency = $currency;
                $movementUnitCost = $unitCost;
                $movementTotalCost = Decimal::multiply($delta, $unitCost);
                $movementCurrency = $currency;
            } elseif (Decimal::compare($next, '0') > 0) {
                // Unpriced adjustments/transfers must never silently inherit a guessed cost.
                $averageUnitCost = null;
                $valuationCurrency = null;
            }
        } elseif (Decimal::compare($delta, '0') < 0 && $averageUnitCost !== null && $valuationCurrency !== null) {
            $movementUnitCost = $averageUnitCost;
            $movementTotalCost = Decimal::multiply(substr($delta, 1), $averageUnitCost);
            $movementCurrency = $valuationCurrency;
        }

        if (Decimal::compare($next, '0') === 0) {
            $averageUnitCost = null;
            $valuationCurrency = null;
        }

        DB::table('operations_stock_balances')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('id', $balance->id)
            ->update([
                'quantity' => $next,
                'average_unit_cost' => $averageUnitCost,
                'valuation_currency' => $valuationCurrency,
                'updated_at' => now(),
            ]);
        DB::table('operations_inventory_movements')->insert([
            'tenant_id' => $tenantId, 'workspace_id' => $workspaceId, 'warehouse_id' => $warehouseId, 'product_id' => $productId,
            'type' => $type, 'reason' => $reason, 'quantity' => $delta, 'reference_type' => $referenceType, 'reference_id' => $referenceId,
            'entered_quantity' => $enteredQuantity,
            'entered_unit_id' => $enteredUnitId,
            'unit_conversion_factor' => $conversionFactor,
            'unit_cost' => $movementUnitCost, 'total_cost' => $movementTotalCost, 'valuation_currency' => $movementCurrency,
            'idempotency_key' => $key, 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function adjustInventory(int $workspaceId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $actor, $data) {
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [(int) $data['warehouse_id']]) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $reason = filled($data['reason'] ?? null) ? trim((string) $data['reason']) : null;
            $unitCost = isset($data['unit_cost']) ? Decimal::add((string) $data['unit_cost'], '0') : null;
            $currency = isset($data['currency']) ? strtoupper(trim((string) $data['currency'])) : null;
            if (($unitCost === null) !== ($currency === null) || (($unitCost !== null || ! empty($data['opening_valuation'])) && $data['direction'] !== 'in')) {
                throw ValidationException::withMessages(['unit_cost' => 'برای ارزش‌گذاری، بهای واحد و ارز را فقط در ورود موجودی با هم ثبت کنید.']);
            }
            if ($unitCost !== null || ! empty($data['opening_valuation'])) {
                $this->assertFinanceWritePermission((int) $workspace->getKey(), $actor);
                $organizationCurrency = strtoupper((string) DB::table('organizations')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->value('currency'));
                if ($currency !== $organizationCurrency) {
                    throw ValidationException::withMessages(['currency' => 'ارز ارزش‌گذاری باید با ارز عملیاتی Workspace یکسان باشد.']);
                }
            }

            if (! empty($data['opening_valuation'])) {
                if ($unitCost === null || Decimal::compare($unitCost, '0') <= 0 || $reason === null) {
                    throw ValidationException::withMessages(['unit_cost' => 'برای ارزش‌گذاری افتتاحیه، بهای مثبت، ارز و دلیل ثبت لازم است.']);
                }
                $existingValuation = DB::table('operations_inventory_movements')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('idempotency_key', $data['idempotency_key'])->first();
                if ($existingValuation) {
                    if ($existingValuation->type === 'opening_valuation'
                        && (int) $existingValuation->product_id === (int) $data['product_id']
                        && (int) $existingValuation->warehouse_id === (int) $data['warehouse_id']
                        && Decimal::compare((string) $existingValuation->unit_cost, $unitCost) === 0
                        && strtoupper((string) $existingValuation->valuation_currency) === $currency
                        && (string) $existingValuation->reason === $reason) {
                        // A prior release may have created the immutable zero-quantity
                        // valuation movement before the GL bridge was installed. An
                        // identical finance-authorized retry safely fills the missing
                        // source-to-journal link without changing physical quantity.
                        $this->manufacturingCostingLedger->postOpeningValuation(
                            $workspace,
                            $actor,
                            (int) $existingValuation->id,
                        );

                        return;
                    }

                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای ارزش‌گذاری متفاوتی استفاده شده است.']);
                }
                $balance = DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('product_id', (int) $data['product_id'])->where('warehouse_id', (int) $data['warehouse_id'])
                    ->lockForUpdate()->first();
                if (! $balance || Decimal::compare((string) $balance->quantity, '0') <= 0) {
                    throw ValidationException::withMessages(['quantity' => 'برای ارزش‌گذاری افتتاحیه باید موجودی فیزیکی مثبت از قبل ثبت شده باشد.']);
                }
                if ($balance->average_unit_cost !== null || $balance->valuation_currency !== null) {
                    throw ValidationException::withMessages(['unit_cost' => 'این موجودی قبلاً ارزش‌گذاری شده است و ارزش‌گذاری مجدد مستقیم مجاز نیست.']);
                }
                DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('warehouse_id', (int) $data['warehouse_id'])
                    ->where('product_id', (int) $data['product_id'])
                    ->where('id', $balance->id)
                    ->update([
                        'average_unit_cost' => $unitCost,
                        'valuation_currency' => $currency,
                        'updated_at' => now(),
                    ]);
                $openingMovementId = (int) DB::table('operations_inventory_movements')->insertGetId([
                    'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                    'warehouse_id' => (int) $data['warehouse_id'], 'product_id' => (int) $data['product_id'],
                    'type' => 'opening_valuation', 'reason' => $reason, 'quantity' => '0.0000',
                    'reference_type' => 'opening_valuation', 'reference_id' => null,
                    'unit_cost' => $unitCost, 'total_cost' => Decimal::multiply((string) $balance->quantity, $unitCost),
                    'valuation_currency' => $currency, 'idempotency_key' => $data['idempotency_key'],
                    'created_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->manufacturingCostingLedger->postOpeningValuation($workspace, $actor, $openingMovementId);
                $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'operations.inventory.opening_valued', 'operations_product', (int) $data['product_id'], [
                    'branch_id' => $branchIds[0] ?? null,
                    'warehouse_id' => (int) $data['warehouse_id'], 'has_reason' => true,
                ]);

                return;
            }

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $data['product_id'])
                ->where('status', 'active')
                ->first();
            if (! $product || ! $product->track_inventory) {
                throw ValidationException::withMessages(['product_id' => 'کالای فعال و دارای کنترل موجودی انتخاب کنید.']);
            }

            $conversion = app(MeasurementUnitConversionService::class)->toStockUnit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $product,
                (string) $data['quantity'],
                isset($data['unit_id']) ? (int) $data['unit_id'] : null,
                'inventory',
            );
            $baseQuantity = $conversion['quantity'];

            if ($unitCost !== null && (int) $conversion['source_unit']->id !== (int) $conversion['target_unit']->id) {
                if ($conversion['source_unit']->factor_to_base !== null && $conversion['target_unit']->factor_to_base !== null) {
                    $unitCost = Decimal::multiplyDivide(
                        $unitCost,
                        (string) $conversion['target_unit']->factor_to_base,
                        (string) $conversion['source_unit']->factor_to_base,
                    );
                } else {
                    $unitCost = Decimal::divide($unitCost, $conversion['factor']);
                }
            }

            $delta = $data['direction'] === 'in' ? $baseQuantity : '-'.$baseQuantity;
            $this->applyStock(
                $tenant->id, $workspace->id, (int) $data['product_id'], (int) $data['warehouse_id'],
                $delta, $data['idempotency_key'], $actor->id, 'adjustment', 'manual_adjustment', null, $reason,
                $unitCost, $currency, (string) $data['quantity'], (int) $conversion['source_unit']->id, $conversion['factor'],
            );
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.inventory.adjusted', 'operations_product', (int) $data['product_id'], [
                'branch_id' => $branchIds[0] ?? null,
                'direction' => $data['direction'], 'has_reason' => $reason !== null, 'has_valuation' => $unitCost !== null,
            ]);
        });
    }

    public function transferInventory(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            $fromWarehouseId = (int) $data['from_warehouse_id'];
            $toWarehouseId = (int) $data['to_warehouse_id'];
            $productId = (int) $data['product_id'];
            $sourceUnitId = isset($data['unit_id']) ? (int) $data['unit_id'] : null;
            try {
                $enteredQuantity = Decimal::add(trim((string) $data['quantity']), '0');
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages([
                    'quantity' => 'مقدار انتقال باید یک عدد معتبر با حداکثر چهار رقم اعشار باشد.',
                ]);
            }
            $reason = filled($data['reason'] ?? null) ? trim((string) $data['reason']) : null;
            $idempotencyKey = trim((string) $data['idempotency_key']);

            if (Decimal::compare($enteredQuantity, '0') <= 0) {
                throw ValidationException::withMessages(['quantity' => 'مقدار انتقال باید بیشتر از صفر باشد.']);
            }
            if ($reason !== null && mb_strlen($reason) > 255) {
                throw ValidationException::withMessages(['reason' => 'دلیل انتقال بیش از حد مجاز طولانی است.']);
            }
            if ($fromWarehouseId === $toWarehouseId) {
                throw ValidationException::withMessages([
                    'to_warehouse_id' => 'انبار مبدأ و مقصد باید متفاوت باشند.',
                ]);
            }
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای انتقال معتبر نیست.']);
            }

            $branchIds = $this->branchIdsForWarehouses($workspaceId, [$fromWarehouseId, $toWarehouseId], requireActive: false);
            if ($branchIds === null || count($branchIds) > 1) {
                throw ValidationException::withMessages([
                    'to_warehouse_id' => 'انتقال میان شعب باید از گردش‌کار رسمی انتقال بین شعب انجام شود.',
                ]);
            }

            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $productId)
                ->where('status', 'active')
                ->first();
            if (! $product || ! $product->track_inventory) {
                throw ValidationException::withMessages(['product_id' => 'کالای فعال و دارای موجودی انتخاب کنید.']);
            }
            $conversion = app(MeasurementUnitConversionService::class)->toStockUnit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $product,
                $enteredQuantity,
                $sourceUnitId,
                'inventory',
            );
            $quantity = $conversion['quantity'];

            $payloadHash = hash('sha256', json_encode([
                'tenant_id' => (int) $tenant->id,
                'workspace_id' => (int) $workspace->id,
                'actor_id' => (int) $actor->id,
                'product_id' => $productId,
                'from_warehouse_id' => $fromWarehouseId,
                'to_warehouse_id' => $toWarehouseId,
                'quantity' => $quantity,
                'entered_quantity' => $enteredQuantity,
                'unit_id' => (int) $conversion['source_unit']->id,
                'conversion_factor' => $conversion['factor'],
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('operations_inventory_transfers')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای انتقال دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            // New transfers require active warehouses; exact retries above may
            // replay after an empty warehouse was safely deactivated.
            $this->branchIdsForWarehouses($workspaceId, [$fromWarehouseId, $toWarehouseId]);

            $transferId = (int) DB::table('operations_inventory_transfers')->insertGetId([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'product_id' => $productId,
                'from_warehouse_id' => $fromWarehouseId,
                'to_warehouse_id' => $toWarehouseId,
                'quantity' => $quantity,
                'entered_quantity' => $enteredQuantity,
                'entered_unit_id' => (int) $conversion['source_unit']->id,
                'unit_conversion_factor' => $conversion['factor'],
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sourceBalance = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $fromWarehouseId)->where('product_id', $productId)
                ->lockForUpdate()->first();
            $transferUnitCost = $sourceBalance?->average_unit_cost !== null
                ? (string) $sourceBalance->average_unit_cost
                : null;
            $transferCurrency = $sourceBalance?->valuation_currency !== null
                ? (string) $sourceBalance->valuation_currency
                : null;

            $outMovementKey = hash('sha256', $idempotencyKey.':out');
            $inMovementKey = hash('sha256', $idempotencyKey.':in');
            $this->applyStock(
                $tenant->id, $workspace->id, $productId, $fromWarehouseId,
                '-'.$quantity, $outMovementKey, $actor->id,
                'transfer_out', 'warehouse_transfer', $transferId, $reason, null, null,
                $enteredQuantity, (int) $conversion['source_unit']->id, $conversion['factor'],
            );
            $this->applyStock(
                $tenant->id, $workspace->id, $productId, $toWarehouseId,
                $quantity, $inMovementKey, $actor->id,
                'transfer_in', 'warehouse_transfer', $transferId, $reason, $transferUnitCost, $transferCurrency,
                $enteredQuantity, (int) $conversion['source_unit']->id, $conversion['factor'],
                allowTraceabilityInflow: true,
            );

            $outMovementId = (int) DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $outMovementKey)
                ->value('id');
            $inMovementId = (int) DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $inMovementKey)
                ->value('id');

            if ($outMovementId < 1 || $inMovementId < 1) {
                throw ValidationException::withMessages([
                    'quantity' => 'گردش‌های موجودی انتقال برای ثبت ردیابی پیدا نشدند.',
                ]);
            }

            app(InventoryTraceabilityService::class)->mirrorWarehouseTransfer(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
                $fromWarehouseId,
                $toWarehouseId,
                $outMovementId,
                $inMovementId,
                $actor,
            );

            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.inventory.transferred', 'operations_inventory_transfer', $transferId, [
                'branch_ids' => $branchIds,
                'product_id' => $productId,
                'quantity' => $quantity,
                'from_warehouse_id' => $fromWarehouseId,
                'to_warehouse_id' => $toWarehouseId,
            ]);

            return $transferId;
        });
    }

    public function recordStocktake(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            $warehouseId = (int) $data['warehouse_id'];
            $idempotencyKey = trim((string) $data['idempotency_key']);
            $reason = trim((string) $data['reason']);

            if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
                throw ValidationException::withMessages(['reason' => 'دلیل موجودی‌گیری باید بین ۳ تا ۲۵۵ نویسه باشد.']);
            }
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای موجودی‌گیری معتبر نیست.']);
            }

            try {
                $items = collect($data['items'])
                    ->map(static function (array $item): array {
                        if (array_key_exists('traceability', $item) && ! is_array($item['traceability'])) {
                            throw ValidationException::withMessages([
                                'items' => 'ساختار ردیابی بچ و سریال برای موجودی‌گیری معتبر نیست.',
                            ]);
                        }

                        return [
                            'product_id' => (int) $item['product_id'],
                            'unit_id' => isset($item['unit_id']) ? (int) $item['unit_id'] : null,
                            'counted_quantity' => Decimal::add(trim((string) $item['counted_quantity']), '0'),
                            'note' => filled($item['note'] ?? null) ? trim((string) $item['note']) : null,
                            'traceability_supplied' => array_key_exists('traceability', $item),
                            'traceability' => $item['traceability'] ?? [],
                        ];
                    })
                    ->sortBy('product_id')
                    ->values();
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages([
                    'items' => 'مقدار شمارش‌شده باید یک عدد معتبر با حداکثر چهار رقم اعشار باشد.',
                ]);
            }
            foreach ($items as $item) {
                if (Decimal::compare($item['counted_quantity'], '0') < 0
                    || ($item['note'] !== null && mb_strlen($item['note']) > 255)
                    || count($item['traceability']) > 100) {
                    throw ValidationException::withMessages([
                        'items' => 'مقدار شمارش‌شده نمی‌تواند منفی باشد، یادداشت حداکثر ۲۵۵ نویسه است و برای هر قلم حداکثر ۱۰۰ شناسه ردیابی مجاز است.',
                    ]);
                }
            }
            $productIds = $items->pluck('product_id');

            if ($items->isEmpty() || $items->count() > 100 || $productIds->unique()->count() !== $productIds->count()) {
                throw ValidationException::withMessages(['items' => 'اقلام موجودی‌گیری باید یکتا و بین ۱ تا ۱۰۰ قلم باشند.']);
            }

            $branchIds = $this->branchIdsForWarehouses($workspaceId, [$warehouseId], requireActive: false) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);

            $payloadHash = hash('sha256', json_encode([
                'tenant_id' => (int) $tenant->id,
                'workspace_id' => (int) $workspace->id,
                'actor_id' => (int) $actor->id,
                'warehouse_id' => $warehouseId,
                'reason' => $reason,
                'items' => $items->all(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('operations_stocktakes')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای موجودی‌گیری دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            $lockedProducts = DB::table('operations_products')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->whereIn('id', $productIds->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($lockedProducts->count() !== $productIds->count()) {
                throw ValidationException::withMessages(['items' => 'یکی از کالاها متعلق به این فضای کاری نیست.']);
            }

            foreach ($lockedProducts as $product) {
                if ($product->status !== 'active' || $product->type !== 'product' || ! $product->track_inventory) {
                    throw ValidationException::withMessages(['items' => 'یکی از کالاها فعال نیست یا کنترل موجودی ندارد.']);
                }
            }

            $items = $items->map(function (array $item) use ($lockedProducts, $tenant, $workspace): array {
                $product = $lockedProducts->get($item['product_id']);
                if (! $product) {
                    throw ValidationException::withMessages(['items' => 'کالای موجودی‌گیری متعلق به این فضای کاری نیست.']);
                }

                $conversion = app(MeasurementUnitConversionService::class)->toStockUnit(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $product,
                    $item['counted_quantity'],
                    $item['unit_id'],
                    'inventory',
                );

                $traceability = [];
                foreach ($item['traceability'] as $scan) {
                    if (! is_array($scan)
                        || ! is_scalar($scan['quantity'] ?? null)
                        || ! is_string($scan['raw_value'] ?? null)) {
                        throw ValidationException::withMessages([
                            'items' => 'ساختار شناسه ردیابی موجودی‌گیری معتبر نیست.',
                        ]);
                    }

                    try {
                        $enteredTraceQuantity = Decimal::add(trim((string) $scan['quantity']), '0');
                    } catch (\InvalidArgumentException) {
                        throw ValidationException::withMessages([
                            'items' => 'مقدار هر شناسه ردیابی باید عددی با حداکثر چهار رقم اعشار باشد.',
                        ]);
                    }

                    $traceability[] = [
                        ...$scan,
                        'quantity' => Decimal::multiply($enteredTraceQuantity, $conversion['factor']),
                    ];
                }

                return [
                    ...$item,
                    'entered_quantity' => $item['counted_quantity'],
                    'entered_unit_id' => (int) $conversion['source_unit']->id,
                    'unit_conversion_factor' => $conversion['factor'],
                    'counted_quantity' => $conversion['quantity'],
                    'traceability' => $traceability,
                ];
            });

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('id', $warehouseId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $warehouse) {
                throw ValidationException::withMessages(['warehouse_id' => 'انبار فعال و متعلق به همین فضای کاری انتخاب کنید.']);
            }

            $stocktakeId = (int) DB::table('operations_stocktakes')->insertGetId([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'warehouse_id' => $warehouseId,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->id,
                'recorded_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $adjustedCount = 0;
            $traceabilityInitializedCount = 0;
            $traceabilityService = app(InventoryTraceabilityService::class);

            foreach ($items as $item) {
                $productId = (int) $item['product_id'];
                $balance = DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('product_id', $productId)
                    ->where('warehouse_id', $warehouseId)
                    ->lockForUpdate()
                    ->first();

                if (! $balance) {
                    DB::table('operations_stock_balances')->insert([
                        'tenant_id' => $tenant->id,
                        'workspace_id' => $workspace->id,
                        'product_id' => $productId,
                        'warehouse_id' => $warehouseId,
                        'quantity' => '0.0000',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $balance = DB::table('operations_stock_balances')
                        ->where('tenant_id', $tenant->id)
                        ->where('workspace_id', $workspace->id)
                        ->where('product_id', $productId)
                        ->where('warehouse_id', $warehouseId)
                        ->lockForUpdate()
                        ->first();
                }

                $systemQuantity = Decimal::add((string) $balance->quantity, '0');
                $countedQuantity = Decimal::add((string) $item['counted_quantity'], '0');
                $difference = Decimal::add($countedQuantity, '-'.$systemQuantity);
                $stocktakeItemId = (int) DB::table('operations_stocktake_items')->insertGetId([
                    'tenant_id' => $tenant->id,
                    'workspace_id' => $workspace->id,
                    'stocktake_id' => $stocktakeId,
                    'product_id' => $productId,
                    'system_quantity' => $systemQuantity,
                    'counted_quantity' => $countedQuantity,
                    'difference_quantity' => $difference,
                    'entered_quantity' => $item['entered_quantity'],
                    'entered_unit_id' => $item['entered_unit_id'],
                    'unit_conversion_factor' => $item['unit_conversion_factor'],
                    'note' => $item['note'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $traceabilityPlan = null;
                if ($item['traceability_supplied']) {
                    $traceabilityPlan = $traceabilityService->prepareStocktakeCounts(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        $productId,
                        $warehouseId,
                        $actor,
                        $systemQuantity,
                        $countedQuantity,
                        $item['traceability'],
                    );
                } elseif ($traceabilityService->hasProductTraceabilityHistory(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $productId,
                )) {
                    throw ValidationException::withMessages([
                        'items' => 'این کالا موجودی دارای بچ یا سریال دارد؛ برای جرد دقیق، تمام بچ‌ها و سریال‌ها را اسکن کنید.',
                    ]);
                }

                $movementIds = [];
                $adjustments = [];

                if (($traceabilityPlan['baseline_initialization'] ?? false) === true) {
                    if (($balance->average_unit_cost === null) !== ($balance->valuation_currency === null)) {
                        throw ValidationException::withMessages([
                            'unit_cost' => 'ارزش‌گذاری افتتاحیهٔ موجودی با ارز یا بهای ناقص قابل بازطبقه‌بندی نیست.',
                        ]);
                    }

                    $openingUnitCost = $balance->average_unit_cost !== null
                        ? (string) $balance->average_unit_cost
                        : null;
                    $openingCurrency = $balance->valuation_currency !== null
                        ? (string) $balance->valuation_currency
                        : null;
                    $openingKey = hash('sha256', 'stocktake:'.$stocktakeId.':'.$productId.':traceability-opening');
                    $this->applyStock(
                        $tenant->id,
                        $workspace->id,
                        $productId,
                        $warehouseId,
                        $systemQuantity,
                        $openingKey,
                        $actor->id,
                        'stocktake_adjustment',
                        'stocktake_traceability_opening',
                        $stocktakeId,
                        $reason,
                        $openingUnitCost,
                        $openingCurrency,
                        $systemQuantity,
                        (int) $lockedProducts[$productId]->unit_id,
                        '1.0000000000',
                        allowTraceabilityInflow: true,
                    );

                    $openingMovementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('idempotency_key', $openingKey)
                        ->value('id');
                    if ($openingMovementId < 1) {
                        throw ValidationException::withMessages([
                            'items' => 'گردش افتتاحیه ردیابی موجودی پیدا نشد.',
                        ]);
                    }

                    $traceabilityService->attachStocktakeOpeningMovement(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        $productId,
                        $openingMovementId,
                        $stocktakeId,
                        $actor,
                        $item['traceability'],
                    );

                    // Counter-movement keeps physical quantity and valuation
                    // unchanged while the positive immutable movement becomes
                    // the source of the opening lot/serial allocations.
                    $offsetKey = hash('sha256', 'stocktake:'.$stocktakeId.':'.$productId.':traceability-offset');
                    $this->applyStock(
                        $tenant->id,
                        $workspace->id,
                        $productId,
                        $warehouseId,
                        '-'.$systemQuantity,
                        $offsetKey,
                        $actor->id,
                        'stocktake_adjustment',
                        'stocktake_traceability_offset',
                        $stocktakeId,
                        $reason,
                        allowTraceabilityReconciliation: true,
                    );

                    $offsetMovementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('idempotency_key', $offsetKey)
                        ->value('id');
                    if ($offsetMovementId < 1) {
                        throw ValidationException::withMessages([
                            'items' => 'گردش جبرانی افتتاحیه ردیابی موجودی پیدا نشد.',
                        ]);
                    }

                    $traceabilityInitializedCount++;
                }

                if (($traceabilityPlan['tracked'] ?? false) === true) {
                    foreach ($traceabilityPlan['units'] as $traceUnit) {
                        if (Decimal::compare($traceUnit['difference_quantity'], '0') !== 0) {
                            $adjustments[] = [
                                'traceability_unit_id' => (int) $traceUnit['traceability_unit_id'],
                                'difference_quantity' => (string) $traceUnit['difference_quantity'],
                            ];
                        }
                    }
                } elseif (Decimal::compare($difference, '0') !== 0) {
                    $adjustments[] = [
                        'traceability_unit_id' => null,
                        'difference_quantity' => $difference,
                    ];
                }

                // Post additions before reductions so a balanced lot-to-lot
                // recount does not temporarily cross the reserved-stock floor.
                usort(
                    $adjustments,
                    static fn (array $left, array $right): int =>
                        (Decimal::compare($left['difference_quantity'], '0') > 0 ? 0 : 1)
                        <=>
                        (Decimal::compare($right['difference_quantity'], '0') > 0 ? 0 : 1),
                );

                foreach ($adjustments as $adjustment) {
                    $unitId = $adjustment['traceability_unit_id'];
                    $delta = $adjustment['difference_quantity'];
                    $movementKey = $unitId === null
                        ? hash('sha256', 'stocktake:'.$stocktakeId.':'.$productId)
                        : hash('sha256', 'stocktake:'.$stocktakeId.':'.$productId.':trace:'.$unitId);
                    $isAddition = Decimal::compare($delta, '0') > 0;

                    $this->applyStock(
                        $tenant->id,
                        $workspace->id,
                        $productId,
                        $warehouseId,
                        $delta,
                        $movementKey,
                        $actor->id,
                        'stocktake_adjustment',
                        'stocktake',
                        $stocktakeId,
                        $reason,
                        $isAddition && $balance->average_unit_cost !== null
                            ? (string) $balance->average_unit_cost
                            : null,
                        $isAddition && $balance->valuation_currency !== null
                            ? (string) $balance->valuation_currency
                            : null,
                        $delta,
                        (int) $lockedProducts[$productId]->unit_id,
                        '1.0000000000',
                        $unitId !== null,
                        allowTraceabilityInflow: $unitId !== null,
                    );

                    if ($unitId !== null) {
                        $movementId = (int) DB::table('operations_inventory_movements')
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->where('idempotency_key', $movementKey)
                            ->value('id');
                        if ($movementId < 1) {
                            throw ValidationException::withMessages([
                                'items' => 'گردش اصلاحی بچ یا سریال برای موجودی‌گیری پیدا نشد.',
                            ]);
                        }
                        $movementIds[$unitId] = $movementId;
                    }
                    $adjustedCount++;
                }

                if (($traceabilityPlan['tracked'] ?? false) === true) {
                    $traceabilityService->recordStocktakeSnapshot(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        $productId,
                        $stocktakeId,
                        $stocktakeItemId,
                        $actor,
                        $traceabilityPlan,
                        $movementIds,
                    );
                }
            }

            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.inventory.stocktake_recorded', 'operations_stocktake', $stocktakeId, [
                'branch_ids' => $branchIds,
                'item_count' => $items->count(),
                'adjusted_count' => $adjustedCount,
                'traceability_initialized_count' => $traceabilityInitializedCount,
            ]);

            return $stocktakeId;
        });
    }

    public function applyBranchTransferInventory(
        int $workspaceId,
        User $actor,
        int $tenantId,
        int $transferId,
        int $transitWarehouseId,
        array $items,
        array $branchIds,
        string $phase,
    ): void {
        if (! in_array($phase, ['ship', 'receive'], true)) {
            throw ValidationException::withMessages([
                'phase' => 'مرحله ثبت گردش موجودی انتقال معتبر نیست.',
            ]);
        }

        DB::transaction(function () use (
            $workspaceId,
            $actor,
            $tenantId,
            $transferId,
            $transitWarehouseId,
            $items,
            $branchIds,
            $phase,
        ): void {
            [$tenant, $workspace] = $this->context(
                $workspaceId,
                $actor,
                true,
                $branchIds,
                true,
            );

            if ((int) $tenant->getKey() !== $tenantId) {
                throw new AuthorizationException('انتقال به Tenant فعال تعلق ندارد.');
            }

            foreach ($items as $item) {
                $itemId = (int) $item['id'];
                $productId = (int) $item['product_id'];
                $quantity = (string) $item['quantity'];
                $baseKey = 'branch-transfer-'.$transferId.'-item-'.$itemId;

                if ($phase === 'ship') {
                    $sourceBalance = DB::table('operations_stock_balances')
                        ->where('tenant_id', $tenantId)->where('workspace_id', $workspaceId)
                        ->where('product_id', $productId)->where('warehouse_id', (int) $item['source_warehouse_id'])
                        ->lockForUpdate()->first();
                    $transferUnitCost = $sourceBalance?->average_unit_cost !== null
                        ? (string) $sourceBalance->average_unit_cost
                        : null;
                    $transferCurrency = $sourceBalance?->valuation_currency !== null
                        ? (string) $sourceBalance->valuation_currency
                        : null;

                    $sourceMovementKey = $baseKey.'-source-out';
                    $transitMovementKey = $baseKey.'-transit-in';
                    $this->applyStock(
                        $tenantId,
                        $workspaceId,
                        $productId,
                        (int) $item['source_warehouse_id'],
                        '-'.$quantity,
                        $sourceMovementKey,
                        (int) $actor->getKey(),
                        'branch_transfer_out',
                        'branch_operation_transfer',
                        $transferId,
                    );

                    $this->applyStock(
                        $tenantId,
                        $workspaceId,
                        $productId,
                        $transitWarehouseId,
                        $quantity,
                        $transitMovementKey,
                        (int) $actor->getKey(),
                        'branch_transfer_in_transit',
                        'branch_operation_transfer',
                        $transferId,
                        null,
                        $transferUnitCost,
                        $transferCurrency,
                        allowTraceabilityInflow: true,
                    );

                    $sourceMovementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->where('idempotency_key', $sourceMovementKey)
                        ->value('id');
                    $transitMovementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->where('idempotency_key', $transitMovementKey)
                        ->value('id');

                    if ($sourceMovementId < 1 || $transitMovementId < 1) {
                        throw ValidationException::withMessages([
                            'quantity' => 'گردش‌های ارسال بین‌شعبه‌ای برای ثبت ردیابی پیدا نشدند.',
                        ]);
                    }

                    app(InventoryTraceabilityService::class)->mirrorBranchTransfer(
                        $tenantId,
                        $workspaceId,
                        $productId,
                        (int) $item['source_warehouse_id'],
                        $transitWarehouseId,
                        $sourceMovementId,
                        $transitMovementId,
                        $actor,
                        'ship',
                        $item['traceability_units'] ?? [],
                    );
                } else {
                    $transitBalance = DB::table('operations_stock_balances')
                        ->where('tenant_id', $tenantId)->where('workspace_id', $workspaceId)
                        ->where('product_id', $productId)->where('warehouse_id', $transitWarehouseId)
                        ->lockForUpdate()->first();
                    $transferUnitCost = $transitBalance?->average_unit_cost !== null
                        ? (string) $transitBalance->average_unit_cost
                        : null;
                    $transferCurrency = $transitBalance?->valuation_currency !== null
                        ? (string) $transitBalance->valuation_currency
                        : null;

                    $transitOutMovementKey = $baseKey.'-transit-out';
                    $destinationMovementKey = $baseKey.'-destination-in';
                    $this->applyStock(
                        $tenantId,
                        $workspaceId,
                        $productId,
                        $transitWarehouseId,
                        '-'.$quantity,
                        $transitOutMovementKey,
                        (int) $actor->getKey(),
                        'branch_transfer_out_transit',
                        'branch_operation_transfer',
                        $transferId,
                    );

                    $this->applyStock(
                        $tenantId,
                        $workspaceId,
                        $productId,
                        (int) $item['destination_warehouse_id'],
                        $quantity,
                        $destinationMovementKey,
                        (int) $actor->getKey(),
                        'branch_transfer_received',
                        'branch_operation_transfer',
                        $transferId,
                        null,
                        $transferUnitCost,
                        $transferCurrency,
                        allowTraceabilityInflow: true,
                    );

                    $transitOutMovementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->where('idempotency_key', $transitOutMovementKey)
                        ->value('id');
                    $destinationMovementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->where('idempotency_key', $destinationMovementKey)
                        ->value('id');

                    if ($transitOutMovementId < 1 || $destinationMovementId < 1) {
                        throw ValidationException::withMessages([
                            'quantity' => 'گردش‌های دریافت بین‌شعبه‌ای برای ثبت ردیابی پیدا نشدند.',
                        ]);
                    }

                    app(InventoryTraceabilityService::class)->mirrorBranchTransfer(
                        $tenantId,
                        $workspaceId,
                        $productId,
                        $transitWarehouseId,
                        (int) $item['destination_warehouse_id'],
                        $transitOutMovementId,
                        $destinationMovementId,
                        $actor,
                        'receive',
                    );
                }
            }

            $this->audit(
                $tenantId,
                $workspaceId,
                (int) $actor->getKey(),
                $phase === 'ship' ? 'operations.branch_transfer.shipped' : 'operations.branch_transfer.received',
                'branch_operation_transfer',
                $transferId,
                ['branch_ids' => $branchIds, 'item_count' => count($items)],
            );
        });
    }

    private function createOrder(int $workspaceId, User $actor, array $data, string $kind): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data, $kind) {
            $warehouseBranchIds = $this->branchIdsForWarehouses(
                $workspaceId,
                [(int) $data['warehouse_id']],
            ) ?? [];

            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $warehouseBranchIds);
            $table = $kind === 'purchase' ? 'operations_purchase_orders' : 'operations_sales_orders';
            $itemsTable = $kind === 'purchase' ? 'operations_purchase_order_items' : 'operations_sales_order_items';
            $partyId = $data['party_id'] ?? null;
            $sourceReferenceInput = $data['source_reference'] ?? null;
            if ($sourceReferenceInput !== null && ! is_string($sourceReferenceInput)) {
                throw ValidationException::withMessages(['source_reference' => 'شناسه سند مبدأ باید متن معتبر باشد.']);
            }
            $sourceReference = filled($sourceReferenceInput) ? trim((string) $sourceReferenceInput) : null;
            if ($sourceReference !== null && mb_strlen($sourceReference) > 100) {
                throw ValidationException::withMessages(['source_reference' => 'شناسه سند مبدأ نباید بیشتر از ۱۰۰ نویسه باشد.']);
            }
            if ($sourceReference !== null && DB::table($kind === 'purchase' ? 'operations_purchase_orders' : 'operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('source_reference', $sourceReference)
                ->exists()) {
                throw ValidationException::withMessages(['source_reference' => 'این شناسه سند مبدأ قبلاً در همین Workspace ثبت شده است.']);
            }
            $priceListId = $kind === 'sale' && isset($data['price_list_id'])
                ? (int) $data['price_list_id']
                : null;
            if ($partyId) {
                $party = DB::table('operations_parties')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $partyId)->where('status', 'active')->first();
                $expectedType = $kind === 'purchase' ? ['supplier', 'both'] : ['customer', 'both'];
                if (! $party || ! in_array($party->type, $expectedType, true)) {
                    throw ValidationException::withMessages(['party_id' => 'طرف تجاری برای این نوع سند معتبر نیست.']);
                }
            }
            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('id', $data['warehouse_id'])
                ->where('status', 'active')
                ->first();

            if (! $warehouse) {
                throw ValidationException::withMessages(['warehouse_id' => 'انبار معتبر نیست.']);
            }

            $warehouseBranchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;

            $priceList = null;
            $priceListItems = collect();
            if ($priceListId !== null) {
                $priceList = DB::table('operations_price_lists')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('id', $priceListId)
                    ->where('status', 'active')
                    ->where('currency', strtoupper((string) $data['currency']))
                    ->where(function ($query) use ($warehouse): void {
                        $query->whereNull('branch_id')
                            ->orWhere('branch_id', $warehouse->branch_id);
                    })
                    ->where(function ($query): void {
                        $query->whereNull('valid_from')->orWhereDate('valid_from', '<=', now()->toDateString());
                    })
                    ->where(function ($query): void {
                        $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', now()->toDateString());
                    })
                    ->lockForUpdate()
                    ->first();

                if (! $priceList) {
                    throw ValidationException::withMessages([
                        'price_list_id' => 'قیمت‌نامه فعال و معتبر برای ارز و شعبه سفارش انتخاب نشده است.',
                    ]);
                }

                $priceListItems = DB::table('operations_price_list_items')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('price_list_id', $priceList->id)
                    ->get()
                    ->keyBy('product_id');
            }

            $discountPolicy = null;
            $discountMaximum = '0.00';
            $approvalLevelOneThreshold = '0.00';
            $approvalLevelTwoThreshold = '0.00';
            $discountPolicyRevision = null;
            $minimumMarginPercent = '0.00';
            $discountReason = null;

            if ($kind === 'sale') {
                $discountPolicy = DB::table('operations_sales_discount_policies')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($discountPolicy) {
                    $discountMaximum = (string) $discountPolicy->max_discount_percent;
                    $approvalLevelOneThreshold = (string) $discountPolicy->approval_level_1_threshold_percent;
                    $approvalLevelTwoThreshold = (string) $discountPolicy->approval_level_2_threshold_percent;
                    $minimumMarginPercent = (string) $discountPolicy->minimum_margin_percent;
                    $discountPolicyRevision = (int) $discountPolicy->revision;
                }

                $discountReasonInput = $data['discount_reason'] ?? null;
                if ($discountReasonInput !== null && ! is_string($discountReasonInput)) {
                    throw ValidationException::withMessages([
                        'discount_reason' => 'دلیل تخفیف باید متن معتبر باشد.',
                    ]);
                }
                $discountReason = trim((string) ($discountReasonInput ?? ''));
                if ($discountReason !== '' && mb_strlen($discountReason) > 255) {
                    throw ValidationException::withMessages([
                        'discount_reason' => 'دلیل تخفیف نباید بیشتر از ۲۵۵ نویسه باشد.',
                    ]);
                }
            }

            $total = '0.0000';
            $grossTotal = '0.0000';
            $discountTotal = '0.0000';
            $maximumAppliedDiscount = '0.00';
            $productIds = collect($data['items'])
                ->pluck('product_id')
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
                    'items' => 'یکی از کالاها یا خدمات غیرفعال است یا به این Workspace تعلق ندارد.',
                ]);
            }

            $lockedWarehouseQuery = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $data['warehouse_id'])
                ->where('status', 'active');

            if ($warehouseBranchId === null) {
                $lockedWarehouseQuery->whereNull('branch_id');
            } else {
                $lockedWarehouseQuery->where('branch_id', $warehouseBranchId);
            }

            $warehouse = $lockedWarehouseQuery->lockForUpdate()->first();
            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'انبار در زمان ایجاد سفارش غیرفعال شده یا به شعبه دیگری منتقل شده است.',
                ]);
            }

            $trackedProductIds = $kind === 'sale'
                ? $products
                    ->filter(static fn (object $product): bool => (bool) $product->track_inventory)
                    ->keys()
                    ->map(static fn ($id): int => (int) $id)
                    ->sort()
                    ->values()
                : collect();
            $stockBalances = $trackedProductIds->isEmpty()
                ? collect()
                : DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('warehouse_id', $warehouse->id)
                    ->whereIn('product_id', $trackedProductIds)
                    ->orderBy('product_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('product_id');

            $lines = [];
            foreach ($data['items'] as $line) {
                $product = $products->get((int) $line['product_id']);
                if (! $product) {
                    throw ValidationException::withMessages(['items' => 'یکی از کالاها یا خدمات معتبر نیست.']);
                }
                if ($kind === 'sale' && $product->type === 'service' && $product->track_inventory) {
                    throw ValidationException::withMessages(['items' => 'خدمت نباید موجودی داشته باشد.']);
                }
                $weight = app(WeightMeasurement::class)->normalize(
                    $line,
                    $this->weightUnitForProduct((int) $tenant->getKey(), (int) $workspace->getKey(), $product),
                    (int) $actor->getKey(),
                );
                $isWeightEntry = filled($line['weight_method'] ?? null);
                if ($isWeightEntry) {
                    $quantity = $weight['quantity'];
                    $enteredQuantity = $quantity;
                    $sourceUnit = DB::table('operations_units')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', (int) $product->unit_id)
                        ->first();
                    if (! $sourceUnit) {
                        throw ValidationException::withMessages(['unit_id' => 'واحد پایه کالا معتبر نیست.']);
                    }
                    $conversionFactor = '1.0000000000';
                    $enteredUnitId = (int) $sourceUnit->id;
                    $conversion = [
                        'source_unit' => $sourceUnit,
                        'target_unit' => $sourceUnit,
                        'factor' => $conversionFactor,
                    ];
                } else {
                    $conversion = app(MeasurementUnitConversionService::class)->toStockUnit(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        $product,
                        (string) $line['quantity'],
                        isset($line['unit_id']) ? (int) $line['unit_id'] : null,
                        $kind === 'sale' ? 'sales' : 'purchase',
                    );
                    $quantity = $conversion['quantity'];
                    $enteredQuantity = Decimal::add((string) $line['quantity'], '0');
                    $enteredUnitId = (int) $conversion['source_unit']->id;
                    $conversionFactor = $conversion['factor'];
                }

                if ($priceList !== null) {
                    $listedPrice = $priceListItems->get($product->id);
                    if (! $listedPrice) {
                        throw ValidationException::withMessages([
                            'items' => 'برای یکی از کالاهای سفارش در قیمت‌نامه انتخاب‌شده قیمت ثبت نشده است.',
                        ]);
                    }
                    $price = (string) $listedPrice->unit_price;
                    // POS price lists are denominated in the product stock unit.
                    $enteredUnitPrice = null;
                    $lineTotal = Decimal::multiply($quantity, $price);
                } else {
                    $enteredUnitPrice = (string) $line['unit_price'];
                    if ($conversion['source_unit']->factor_to_base !== null && $conversion['target_unit']->factor_to_base !== null) {
                        $price = Decimal::multiplyDivide(
                            $enteredUnitPrice,
                            (string) $conversion['target_unit']->factor_to_base,
                            (string) $conversion['source_unit']->factor_to_base,
                        );
                    } else {
                        $price = Decimal::divide($enteredUnitPrice, $conversionFactor);
                    }
                    $lineTotal = Decimal::multiply($enteredQuantity, $enteredUnitPrice);
                }

                $discountPercentInput = $line['discount_percent'] ?? '0';
                if (! is_string($discountPercentInput) && ! is_int($discountPercentInput)) {
                    throw ValidationException::withMessages([
                        'items' => 'درصد تخفیف باید عددی معتبر باشد.',
                    ]);
                }
                $discountPercent = trim((string) $discountPercentInput);
                if (preg_match('/^(?:0|[1-9][0-9]{0,2})(?:\.\d{1,2})?$/D', $discountPercent) !== 1
                    || Decimal::compare($discountPercent, '100.00') > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'درصد تخفیف هر قلم باید بین صفر تا ۱۰۰ و حداکثر با دو رقم اعشار باشد.',
                    ]);
                }

                if ($kind !== 'sale' && Decimal::compare($discountPercent, '0') > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'تخفیف قلم در نسخه فعلی فقط برای سفارش فروش پشتیبانی می‌شود.',
                    ]);
                }

                if ($kind === 'sale' && Decimal::compare($discountPercent, $discountMaximum) > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'درصد تخفیف از سقف مجاز سیاست فروش Workspace بیشتر است.',
                    ]);
                }

                $discountAmount = $kind === 'sale'
                    ? Decimal::multiplyDivide($lineTotal, $discountPercent, '100.00')
                    : '0.0000';
                $netLineTotal = Decimal::subtract($lineTotal, $discountAmount);
                $grossTotal = Decimal::add($grossTotal, $lineTotal);
                $discountTotal = Decimal::add($discountTotal, $discountAmount);
                $total = Decimal::add($total, $netLineTotal);

                if (Decimal::compare($discountPercent, $maximumAppliedDiscount) > 0) {
                    $maximumAppliedDiscount = $discountPercent;
                }

                $unitCostSnapshot = null;
                $grossMarginSnapshot = null;
                $marginCurrency = null;

                if ($kind === 'sale' && $product->track_inventory) {
                    $balance = $stockBalances->get((int) $product->id);
                    if ($balance !== null
                        && $balance->average_unit_cost !== null
                        && $balance->valuation_currency !== null
                        && strtoupper((string) $balance->valuation_currency) === strtoupper((string) $data['currency'])) {
                        $unitCostSnapshot = Decimal::add((string) $balance->average_unit_cost, '0');
                        $netUnitPrice = Decimal::multiplyDivide(
                            $price,
                            Decimal::subtract('100.00', $discountPercent),
                            '100.00',
                        );
                        $grossMarginSnapshot = $this->grossMarginPercent($netUnitPrice, $unitCostSnapshot);
                        $marginCurrency = strtoupper((string) $balance->valuation_currency);
                    }

                    if (Decimal::compare($minimumMarginPercent, '0') > 0) {
                        if ($unitCostSnapshot === null || $grossMarginSnapshot === null || $marginCurrency === null) {
                            throw ValidationException::withMessages([
                                'minimum_margin_percent' => 'برای کنترل حاشیه سود این کالا، ارزش‌گذاری موجودی با همان ارز سفارش لازم است؛ ابتدا بهای میانگین موجودی را ثبت یا اصلاح کنید.',
                            ]);
                        }

                        if (Decimal::compare($grossMarginSnapshot, $minimumMarginPercent) < 0) {
                            throw ValidationException::withMessages([
                                'items' => 'حاشیه سود ناخالص یکی از کالاهای موجودی‌دار از حداقل سیاست فروش Workspace کمتر است.',
                            ]);
                        }
                    }
                }

                $lineRecord = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $price,
                    'entered_quantity' => $enteredQuantity,
                    'entered_unit_id' => $enteredUnitId,
                    'unit_conversion_factor' => $conversionFactor,
                    'entered_unit_price' => $enteredUnitPrice,
                    'returned_quantity' => '0.0000',
                    'gross_weight' => $weight['gross_weight'],
                    'tare_weight' => $weight['tare_weight'],
                    'net_weight' => $weight['net_weight'],
                    'weight_unit' => $weight['weight_unit'],
                    'weight_method' => $weight['weight_method'],
                    'weight_recorded_by' => $weight['weight_recorded_by'],
                    'weight_recorded_at' => $weight['weight_recorded_at'],
                ];
                if ($kind === 'sale') {
                    $lineRecord['discount_percent'] = $discountPercent;
                    $lineRecord['discount_amount'] = $discountAmount;
                    $lineRecord['unit_cost_snapshot'] = $unitCostSnapshot;
                    $lineRecord['gross_margin_percent_snapshot'] = $grossMarginSnapshot;
                    $lineRecord['margin_currency'] = $marginCurrency;
                }
                $lines[] = $lineRecord;
            }
            if (filled($data['idempotency_key'] ?? null) && DB::table($table)->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('idempotency_key', $data['idempotency_key'])->exists()) {
                throw ValidationException::withMessages(['idempotency_key' => 'این سفارش قبلاً ثبت شده است.']);
            }
            $hasDiscount = Decimal::compare($discountTotal, '0') > 0;
            if ($kind === 'sale' && $hasDiscount && mb_strlen((string) $discountReason) < 5) {
                throw ValidationException::withMessages([
                    'discount_reason' => 'برای ثبت تخفیف، دلیل ۵ تا ۲۵۵ نویسه‌ای الزامی است.',
                ]);
            }

            $requiredApprovalLevel = 0;
            if ($kind === 'sale' && $hasDiscount) {
                if (! $discountPolicy || Decimal::compare($discountMaximum, '0') <= 0) {
                    throw ValidationException::withMessages([
                        'discount_percent' => 'تا زمان تعریف سیاست تخفیف Workspace، ثبت تخفیف مجاز نیست.',
                    ]);
                }

                if (Decimal::compare($maximumAppliedDiscount, $approvalLevelOneThreshold) > 0) {
                    $requiredApprovalLevel = 1;
                }
                if (Decimal::compare($maximumAppliedDiscount, $approvalLevelTwoThreshold) > 0) {
                    $requiredApprovalLevel = 2;
                }
            }

            $number = strtoupper($kind).'-'.now()->format('YmdHis').'-'.strtoupper(bin2hex(random_bytes(3)));
            $orderValues = [
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'party_id' => $partyId,
                'warehouse_id' => $data['warehouse_id'],
                'number' => $number,
                'status' => 'draft',
                'total_amount' => $total,
                'currency' => strtoupper($data['currency']),
                'created_by' => $actor->id,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'source_reference' => $sourceReference,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if ($kind === 'sale') {
                $orderValues['price_list_id'] = $priceList?->id;
                $orderValues['gross_total_amount'] = $grossTotal;
                $orderValues['discount_total_amount'] = $discountTotal;
                $orderValues['discount_reason'] = $hasDiscount ? $discountReason : null;
                $orderValues['discount_policy_revision'] = $hasDiscount || Decimal::compare($minimumMarginPercent, '0') > 0
                    ? $discountPolicyRevision
                    : null;
                $orderValues['minimum_margin_percent'] = $minimumMarginPercent;
                $orderValues['discount_approval_required_level'] = $requiredApprovalLevel;
                $orderValues['discount_approval_completed_level'] = 0;
                $orderValues['discount_approval_status'] = $requiredApprovalLevel > 0
                    ? 'pending'
                    : 'not_required';
            }
            $id = DB::table($table)->insertGetId($orderValues);
            foreach ($lines as $line) {
                DB::table($itemsTable)->insert([
                    'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id,
                    $kind.'_order_id' => $id, ...$line, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.'.$kind.'.draft_created', 'operations_'.$kind.'_order', $id, [
                'branch_id' => $this->branchIdForWarehouse($tenant->id, $workspace->id, (int) $data['warehouse_id']),
                ...($kind === 'sale' ? [
                    'gross_total_amount' => $grossTotal,
                    'discount_total_amount' => $discountTotal,
                    'discount_policy_revision' => $discountPolicyRevision,
                    'minimum_margin_percent' => $minimumMarginPercent,
                    'discount_approval_required_level' => $requiredApprovalLevel,
                ] : []),
            ]);

            return $id;
        });
    }

    private function weightUnitForProduct(int $tenantId, int $workspaceId, object $product): string
    {
        if (isset($product->unit_id)) {
            $unit = DB::table('operations_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', (int) $product->unit_id)
                ->first(['dimension', 'ucum_code']);

            if ($unit
                && (string) $unit->dimension === 'mass'
                && in_array((string) $unit->ucum_code, ['g', 'kg'], true)) {
                return (string) $unit->ucum_code;
            }
        }

        // Compatibility for historical records which still store "g" or "kg"
        // directly in operations_products.unit.
        return strtolower(trim((string) ($product->unit ?? '')));
    }

    public function updateOrderItemWeight(int $workspaceId, int $orderId, int $itemId, User $actor, string $kind, array $data): void
    {
        if (! in_array($kind, ['sale', 'purchase'], true)) {
            throw ValidationException::withMessages(['kind' => 'نوع سند معتبر نیست.']);
        }

        DB::transaction(function () use ($workspaceId, $orderId, $itemId, $actor, $kind, $data): void {
            $orderTable = $kind === 'sale' ? 'operations_sales_orders' : 'operations_purchase_orders';
            $itemsTable = $kind === 'sale' ? 'operations_sales_order_items' : 'operations_purchase_order_items';
            $foreignKey = $kind === 'sale' ? 'sale_order_id' : 'purchase_order_id';
            $branchIds = $this->branchIdsForOrder($workspaceId, $orderTable, $orderId) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $order = DB::table($orderTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            $editableStatuses = $kind === 'sale' ? ['draft'] : ['draft', 'ordered'];
            if (! $order || ! in_array($order->status, $editableStatuses, true)) {
                throw ValidationException::withMessages(['order' => 'وزن فقط پیش از قطعی‌شدن سند قابل اصلاح است.']);
            }

            $item = DB::table($itemsTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where($foreignKey, $orderId)
                ->where('id', $itemId)
                ->lockForUpdate()
                ->first();

            if (! $item) {
                abort(404);
            }

            if ($kind === 'sale' && DB::table('operations_stock_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $orderId)
                ->where('status', 'reserved')
                ->exists()) {
                throw ValidationException::withMessages(['weight' => 'برای اصلاح وزن ابتدا رزرو موجودی سفارش را آزاد کنید.']);
            }

            if ($kind === 'sale'
                && (int) ($order->discount_approval_completed_level ?? 0) > 0) {
                throw ValidationException::withMessages([
                    'weight' => 'پس از ثبت هر مرحله تأیید تخفیف، اصلاح وزن سفارش نیازمند ثبت پیش‌نویس جدید است.',
                ]);
            }

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $item->product_id)
                ->first();

            if (! $product) {
                abort(404);
            }

            $weight = app(WeightMeasurement::class)->normalize(
                $data,
                $this->weightUnitForProduct((int) $tenant->getKey(), (int) $workspace->getKey(), $product),
                (int) $actor->getKey(),
            );

            DB::table($itemsTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $itemId)
                ->update([
                    'quantity' => $weight['quantity'],
                    'gross_weight' => $weight['gross_weight'],
                    'tare_weight' => $weight['tare_weight'],
                    'net_weight' => $weight['net_weight'],
                    'weight_unit' => $weight['weight_unit'],
                    'weight_method' => $weight['weight_method'],
                    'weight_recorded_by' => $weight['weight_recorded_by'],
                    'weight_recorded_at' => $weight['weight_recorded_at'],
                    'updated_at' => now(),
                ]);

            $newTotal = '0.0000';
            $newGrossTotal = '0.0000';
            $newDiscountTotal = '0.0000';
            $items = DB::table($itemsTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where($foreignKey, $orderId)
                ->get(['id', 'quantity', 'unit_price', ...($kind === 'sale' ? ['discount_percent'] : [])]);

            foreach ($items as $orderItem) {
                $grossLine = Decimal::multiply((string) $orderItem->quantity, (string) $orderItem->unit_price);
                $discountLine = $kind === 'sale'
                    ? Decimal::multiplyDivide($grossLine, (string) ($orderItem->discount_percent ?? '0'), '100.00')
                    : '0.0000';
                $netLine = Decimal::subtract($grossLine, $discountLine);
                $newGrossTotal = Decimal::add($newGrossTotal, $grossLine);
                $newDiscountTotal = Decimal::add($newDiscountTotal, $discountLine);
                $newTotal = Decimal::add($newTotal, $netLine);

                if ($kind === 'sale') {
                    DB::table($itemsTable)
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $orderItem->id)
                        ->update(['discount_amount' => $discountLine, 'updated_at' => now()]);
                }
            }

            $headerUpdates = ['total_amount' => $newTotal, 'updated_at' => now()];
            if ($kind === 'sale') {
                $headerUpdates['gross_total_amount'] = $newGrossTotal;
                $headerUpdates['discount_total_amount'] = $newDiscountTotal;
            }

            DB::table($orderTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->update($headerUpdates);

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'operations.'.$kind.'.weight_updated',
                'operations_'.$kind.'_order_item',
                $itemId,
                [
                    'branch_id' => $this->branchIdForWarehouse($tenant->getKey(), $workspace->getKey(), (int) $order->warehouse_id),
                    'order_id' => $orderId,
                    'quantity' => $weight['quantity'],
                    'weight_method' => $weight['weight_method'],
                ],
            );
        });
    }

    public function createPurchase(int $workspaceId, User $actor, array $data): int
    {
        return $this->createOrder($workspaceId, $actor, $data, 'purchase');
    }

    public function createSale(int $workspaceId, User $actor, array $data): int
    {
        return $this->createOrder($workspaceId, $actor, $data, 'sale');
    }

    /**
     * Reject duplicated order-item references before creating receipt/return lines.
     *
     * @param  array<int, mixed>  $items
     */
    private function assertUniqueOrderItemLines(array $items): void
    {
        if ($items === [] || count($items) > 100) {
            throw ValidationException::withMessages([
                'items' => 'تعداد اقلام باید بین ۱ تا ۱۰۰ قلم باشد.',
            ]);
        }

        $ids = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages([
                    'items' => 'ساختار اقلام سند معتبر نیست.',
                ]);
            }

            $id = filter_var($item['order_item_id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw ValidationException::withMessages([
                    'items' => 'شناسه قلم سفارش معتبر نیست.',
                ]);
            }

            $ids[] = $id;
        }

        if (count(array_unique($ids)) !== count($ids)) {
            throw ValidationException::withMessages([
                'items' => 'هر قلم سفارش فقط یک‌بار در هر درخواست قابل انتخاب است.',
            ]);
        }
    }

    public function receivePurchase(int $workspaceId, int $orderId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $orderId, $actor, $data) {
            $this->assertUniqueOrderItemLines($data['items'] ?? []);
            $branchIds = $this->branchIdsForOrder($workspaceId, 'operations_purchase_orders', $orderId) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $order = DB::table('operations_purchase_orders')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $orderId)->lockForUpdate()->first();
            if (! $order || ! in_array($order->status, ['draft', 'ordered', 'partially_received'], true)) {
                throw ValidationException::withMessages(['order' => 'سفارش خرید قابل دریافت نیست.']);
            }
            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $order->warehouse_id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'دریافت فقط در انبار فعال و متعلق به همین فضای کاری مجاز است.',
                ]);
            }
            if (DB::table('operations_purchase_receipts')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('idempotency_key', $data['idempotency_key'])->exists()) {
                throw ValidationException::withMessages(['idempotency_key' => 'این دریافت قبلاً ثبت شده است.']);
            }
            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'timezone', 'currency_precision', 'rounding_mode']);
            abort_unless($organization, 404);

            $currencyPolicy = app(CurrencyPolicy::class);
            $organizationCurrency = $currencyPolicy->assertCurrency((string) $organization->currency);
            $receiptCurrency = $currencyPolicy->assertCurrency((string) $order->currency);
            $organizationTimezone = (string) ($organization->timezone ?: config('app.timezone', 'UTC'));
            $receivedAt = now('UTC');
            $receiptEffectiveOn = $receivedAt->copy()->setTimezone($organizationTimezone)->toDateString();

            $receiptId = DB::table('operations_purchase_receipts')->insertGetId([
                'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'purchase_order_id' => $orderId,
                'warehouse_id' => $order->warehouse_id, 'idempotency_key' => $data['idempotency_key'],
                'created_by' => $actor->id, 'received_at' => $receivedAt, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $received = false;
            $inventoryExchangeRate = null;
            foreach ($data['items'] as $line) {
                $item = DB::table('operations_purchase_order_items')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('purchase_order_id', $orderId)->where('id', $line['order_item_id'])->lockForUpdate()->first();
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'قلم سفارش معتبر نیست.']);
                }
                $product = DB::table('operations_products')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('id', $item->product_id)
                    ->first();

                if (! $product) {
                    throw ValidationException::withMessages(['items' => 'کالای قلم دریافت معتبر نیست.']);
                }

                $weight = app(WeightMeasurement::class)->normalize(
                    $line,
                    $this->weightUnitForProduct((int) $tenant->getKey(), (int) $workspace->getKey(), $product),
                    (int) $actor->getKey(),
                );
                $quantity = $weight['quantity'];
                if (array_key_exists('traceability', $line) && ! is_array($line['traceability'])) {
                    throw ValidationException::withMessages([
                        'items' => 'ساختار اطلاعات ردیابی رسید معتبر نیست.',
                    ]);
                }
                $traceabilityScans = $line['traceability'] ?? [];
                if ($traceabilityScans !== [] && (! $product->track_inventory || $weight['weight_method'] !== null)) {
                    throw ValidationException::withMessages([
                        'items' => 'ردیابی بچ و سریال فقط برای دریافت عادی کالای انباری پشتیبانی می‌شود.',
                    ]);
                }
                $stockUnit = DB::table('operations_units')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', (int) $product->unit_id)
                    ->first();
                if (! $stockUnit) {
                    throw ValidationException::withMessages(['unit_id' => 'واحد پایه کالا برای دریافت پیدا نشد.']);
                }
                $already = $this->sumDecimalValues(
                    DB::table('operations_purchase_receipt_items')
                        ->where('tenant_id', $tenant->id)
                        ->where('workspace_id', $workspace->id)
                        ->where('purchase_order_item_id', $item->id)
                        ->orderBy('id')
                        ->pluck('quantity'),
                );
                if (Decimal::compare(Decimal::add((string) $already, $quantity), (string) $item->quantity) > 0) {
                    throw ValidationException::withMessages(['quantity' => 'مقدار دریافت از مقدار سفارش بیشتر است.']);
                }
                if ($product->track_inventory) {
                    // Stock valuation is always held in the Workspace base
                    // currency. Receipt/payable snapshots remain in order currency.
                    if ($inventoryExchangeRate === null) {
                        $inventoryExchangeRate = $receiptCurrency === $organizationCurrency
                            ? '1.0000'
                            : app(ResolveFinancialExchangeRate::class)->execute(
                                (int) $tenant->getKey(),
                                (int) $workspace->getKey(),
                                $organizationCurrency,
                                $receiptCurrency,
                                $receiptEffectiveOn,
                            );
                    }
                    $movementKey = hash('sha256', $data['idempotency_key'].':'.$item->id);

                    $inventoryUnitCost = $receiptCurrency === $organizationCurrency
                        ? (string) $item->unit_price
                        : $currencyPolicy->toBase(
                            (string) $item->unit_price,
                            $inventoryExchangeRate,
                            (int) $organization->currency_precision,
                            (string) $organization->rounding_mode,
                        );
                    $this->applyStock(
                        $tenant->id, $workspace->id, (int) $item->product_id, (int) $order->warehouse_id,
                        $quantity, $movementKey,
                        $actor->id, 'purchase_receipt', 'purchase_receipt', (int) $item->id, null,
                        $inventoryUnitCost, $organizationCurrency,
                        $quantity, (int) $stockUnit->id, '1.0000',
                        allowTraceabilityInflow: $traceabilityScans !== [],
                    );

                    if ($traceabilityScans !== []) {
                        $movementId = (int) DB::table('operations_inventory_movements')
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->where('idempotency_key', $movementKey)
                            ->value('id');

                        if ($movementId < 1) {
                            throw ValidationException::withMessages([
                                'items' => 'گردش ورود موجودی برای ثبت ردیابی پیدا نشد.',
                            ]);
                        }

                        app(InventoryTraceabilityService::class)->attachPurchaseReceipt(
                            (int) $tenant->getKey(),
                            (int) $workspace->getKey(),
                            (int) $item->product_id,
                            $movementId,
                            $actor,
                            $traceabilityScans,
                        );
                    }
                }
                DB::table('operations_purchase_receipt_items')->insert([
                    'tenant_id' => $tenant->id,
                    'workspace_id' => $workspace->id,
                    'receipt_id' => $receiptId,
                    'purchase_order_item_id' => $item->id,
                    'quantity' => $quantity,
                    'entered_quantity' => $quantity,
                    'entered_unit_id' => (int) $stockUnit->id,
                    'unit_conversion_factor' => '1.0000',
                    'gross_weight' => $weight['gross_weight'],
                    'tare_weight' => $weight['tare_weight'],
                    'net_weight' => $weight['net_weight'],
                    'weight_unit' => $weight['weight_unit'],
                    'weight_method' => $weight['weight_method'],
                    'weight_recorded_by' => $weight['weight_recorded_by'],
                    'weight_recorded_at' => $weight['weight_recorded_at'],
                    'weight_finalized_by' => $weight['net_weight'] !== null ? $actor->getKey() : null,
                    'weight_finalized_at' => $weight['net_weight'] !== null ? now() : null,
                    'unit_cost_snapshot' => $item->unit_price,
                    'currency' => $order->currency,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $received = true;
            }
            if (! $received) {
                throw ValidationException::withMessages(['items' => 'حداقل یک قلم برای دریافت لازم است.']);
            }
            $allItems = DB::table('operations_purchase_order_items')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('purchase_order_id', $orderId)->get();
            $complete = true;
            foreach ($allItems as $orderedItem) {
                $receivedQty = $this->sumDecimalValues(
                    DB::table('operations_purchase_receipt_items')
                        ->where('tenant_id', $tenant->id)
                        ->where('workspace_id', $workspace->id)
                        ->where('purchase_order_item_id', $orderedItem->id)
                        ->orderBy('id')
                        ->pluck('quantity'),
                );
                if (Decimal::compare((string) $receivedQty, (string) $orderedItem->quantity) < 0) {
                    $complete = false;
                }
            }
            DB::table('operations_purchase_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->update(['status' => $complete ? 'received' : 'partially_received', 'updated_at' => now()]);
            $this->financialDocuments->createDraftPayableForReceipt(
                $workspace->getKey(),
                $actor,
                $orderId,
                $receiptId,
            );
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.purchase.received', 'operations_purchase_order', $orderId, [
                'branch_id' => $this->branchIdForWarehouse($tenant->id, $workspace->id, (int) $order->warehouse_id),
            ]);

            app(WebhookService::class)->queueEvent(
                $workspaceId,
                $actor,
                'purchase.received',
                $receiptId,
                [
                    'purchase_order_id' => $orderId,
                    'receipt_id' => $receiptId,
                    'order_number' => (string) $order->number,
                    'supplier_id' => $order->party_id ? (int) $order->party_id : null,
                    'status' => $complete ? 'received' : 'partially_received',
                    'received_at' => now()->toIso8601String(),
                ],
                true,
            );

            if ($order->party_id) {
                app(SmsService::class)->queueEvent(
                    $workspaceId,
                    (int) $order->party_id,
                    $actor,
                    'purchase.received',
                    $receiptId,
                    [
                        'order_number' => (string) $order->number,
                        'receipt_id' => $receiptId,
                        'status' => $complete ? 'received' : 'partially_received',
                        'currency' => (string) $order->currency,
                    ],
                    true,
                );
            }
        });
    }

    /**
     * Return the Workspace-owned sales discount policy. No policy means
     * discounts remain disabled until a finance manager configures one.
     *
     * @return array<string, mixed>
     */
    public function salesDiscountPolicy(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $policy = DB::table('operations_sales_discount_policies')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first();

        return [
            'configured' => $policy !== null,
            'max_discount_percent' => $policy ? (string) $policy->max_discount_percent : '0.00',
            'approval_level_1_threshold_percent' => $policy ? (string) $policy->approval_level_1_threshold_percent : '0.00',
            'approval_level_2_threshold_percent' => $policy ? (string) $policy->approval_level_2_threshold_percent : '0.00',
            'minimum_margin_percent' => $policy ? (string) $policy->minimum_margin_percent : '0.00',
            'revision' => $policy ? (int) $policy->revision : 0,
        ];
    }

    /**
     * Configure the Workspace discount ceiling and the two approval bands.
     * Policy changes are revisioned and audited; pending orders retain the
     * policy revision and approval level captured when they were created.
     */
    public function updateSalesDiscountPolicy(
        int $workspaceId,
        User $actor,
        array $data,
    ): void {
        DB::transaction(function () use ($workspaceId, $actor, $data): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $this->assertFinanceWritePermission((int) $workspace->getKey(), $actor);

            DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $workspace->getKey())
                ->lockForUpdate()
                ->first(['id']);

            $maximum = $this->normalizeDiscountPercent(
                $data['max_discount_percent'] ?? null,
                'max_discount_percent',
            );
            $levelOne = $this->normalizeDiscountPercent(
                $data['approval_level_1_threshold_percent'] ?? null,
                'approval_level_1_threshold_percent',
            );
            $levelTwo = $this->normalizeDiscountPercent(
                $data['approval_level_2_threshold_percent'] ?? null,
                'approval_level_2_threshold_percent',
            );
            $minimumMargin = $this->normalizeDiscountPercent(
                $data['minimum_margin_percent'] ?? '0.00',
                'minimum_margin_percent',
            );

            if (Decimal::compare($levelOne, $maximum) > 0
                || Decimal::compare($levelTwo, $maximum) > 0
                || Decimal::compare($levelTwo, $levelOne) < 0) {
                throw ValidationException::withMessages([
                    'approval_level_2_threshold_percent' => 'سقف تخفیف باید حداقل برابر هر دو آستانه باشد و آستانه تأیید دوم نباید از آستانه اول کمتر باشد.',
                ]);
            }

            $current = DB::table('operations_sales_discount_policies')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first(['id', 'revision']);

            $revision = $current ? ((int) $current->revision + 1) : 1;
            $values = [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'max_discount_percent' => $maximum,
                'minimum_margin_percent' => $minimumMargin,
                'approval_level_1_threshold_percent' => $levelOne,
                'approval_level_2_threshold_percent' => $levelTwo,
                'revision' => $revision,
                'updated_by' => $actor->getKey(),
                'updated_at' => now(),
            ];

            if ($current) {
                DB::table('operations_sales_discount_policies')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $current->id)
                    ->update($values);
            } else {
                $values['created_at'] = now();
                $policyId = (int) DB::table('operations_sales_discount_policies')->insertGetId($values);
            }

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'operations.sales.discount_policy.updated',
                'operations_sales_discount_policy',
                $current ? (int) $current->id : $policyId,
                [
                    'max_discount_percent' => $maximum,
                    'minimum_margin_percent' => $minimumMargin,
                    'approval_level_1_threshold_percent' => $levelOne,
                    'approval_level_2_threshold_percent' => $levelTwo,
                    'revision' => $revision,
                ],
            );
        });
    }

    /**
     * Calculate gross margin percentage against a positive selling price using
     * decimal arithmetic. Negative values are retained so below-cost pricing is
     * never rounded up to zero.
     */
    private function grossMarginPercent(string $unitPrice, string $unitCost): ?string
    {
        if (Decimal::compare($unitPrice, '0') <= 0) {
            return null;
        }

        $comparison = Decimal::compare($unitPrice, $unitCost);
        if ($comparison === 0) {
            return '0.0000';
        }

        $difference = $comparison > 0
            ? Decimal::subtract($unitPrice, $unitCost)
            : Decimal::subtract($unitCost, $unitPrice);
        $margin = Decimal::multiplyDivide($difference, '100.0000', $unitPrice);

        return $comparison > 0 ? $margin : '-'.$margin;
    }

    /**
     * Approve the next required level for a discounted sales order.
     * Level two requires finance.manage and a different user from level one.
     */
    public function approveSaleOrderDiscount(
        int $workspaceId,
        int $orderId,
        User $actor,
        array $data,
    ): void {
        DB::transaction(function () use ($workspaceId, $orderId, $actor, $data): void {
            $branchIds = $this->branchIdsForOrder($workspaceId, 'operations_sales_orders', $orderId) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $order = DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $order || $order->status !== 'draft') {
                throw ValidationException::withMessages([
                    'order' => 'تأیید تخفیف فقط برای پیش‌نویس سفارش فروش امکان‌پذیر است.',
                ]);
            }

            if ((int) $order->created_by === (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'discount_approval' => 'ثبت‌کننده سفارش نمی‌تواند تخفیف همان سفارش را تأیید کند؛ تأیید باید توسط کاربر مجاز دیگری انجام شود.',
                ]);
            }

            $requiredLevel = (int) $order->discount_approval_required_level;
            $completedLevel = (int) $order->discount_approval_completed_level;
            $nextLevel = $completedLevel + 1;

            if ($requiredLevel < 1
                || $completedLevel >= $requiredLevel
                || $nextLevel > 2
                || $order->discount_approval_status === 'not_required') {
                throw ValidationException::withMessages([
                    'discount_approval' => 'این سفارش مرحله تأیید تخفیف باز ندارد.',
                ]);
            }

            if ($nextLevel === 2) {
                $this->assertFinanceWritePermission((int) $workspace->getKey(), $actor);
                $firstApproval = DB::table('operations_sales_order_discount_approvals')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('sale_order_id', $orderId)
                    ->where('approval_level', 1)
                    ->first(['approved_by']);

                if (! $firstApproval || (int) $firstApproval->approved_by === (int) $actor->getKey()) {
                    throw ValidationException::withMessages([
                        'discount_approval' => 'تأیید دوم باید توسط مدیر مالی متفاوت از تأییدکننده مرحله اول ثبت شود.',
                    ]);
                }
            }

            $reasonInput = $data['reason'] ?? null;
            if (! is_string($reasonInput)) {
                throw ValidationException::withMessages([
                    'reason' => 'شرح تأیید باید متن معتبر باشد.',
                ]);
            }
            $reason = trim($reasonInput);
            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
                throw ValidationException::withMessages([
                    'reason' => 'شرح تأیید باید بین ۵ تا ۲۵۵ نویسه باشد.',
                ]);
            }

            $approvalId = (int) DB::table('operations_sales_order_discount_approvals')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'sale_order_id' => $orderId,
                'approval_level' => $nextLevel,
                'approved_by' => $actor->getKey(),
                'reason' => $reason,
                'approved_at' => now(),
                'created_at' => now(),
            ]);

            $fullyApproved = $nextLevel >= $requiredLevel;
            DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->update([
                    'discount_approval_completed_level' => $nextLevel,
                    'discount_approval_status' => $fullyApproved ? 'approved' : 'pending',
                    'updated_at' => now(),
                ]);

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'operations.sales.discount_approved',
                'operations_sales_order_discount_approval',
                $approvalId,
                [
                    'sale_order_id' => $orderId,
                    'approval_level' => $nextLevel,
                    'required_level' => $requiredLevel,
                    'fully_approved' => $fullyApproved,
                    'discount_policy_revision' => $order->discount_policy_revision === null
                        ? null
                        : (int) $order->discount_policy_revision,
                ],
            );
        });
    }

    private function normalizeDiscountPercent(mixed $value, string $field): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([
                $field => 'درصد باید مقدار عددی معتبر داشته باشد.',
            ]);
        }

        $raw = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,2})(?:\\.\\d{1,2})?$/D', $raw) !== 1
            || Decimal::compare($raw, '100.00') > 0) {
            throw ValidationException::withMessages([
                $field => 'درصد باید بین صفر تا ۱۰۰ و حداکثر با دو رقم اعشار باشد.',
            ]);
        }

        return Decimal::add($raw, '0');
    }

    public function postSale(int $workspaceId, int $orderId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $orderId, $actor, $data) {
            $branchIds = $this->branchIdsForOrder($workspaceId, 'operations_sales_orders', $orderId) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $order = DB::table('operations_sales_orders')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $orderId)->lockForUpdate()->first();
            if (! $order || $order->status !== 'draft') {
                throw ValidationException::withMessages(['order' => 'سفارش فروش قبلاً ثبت شده یا معتبر نیست.']);
            }

            if ((int) $order->discount_approval_required_level > (int) $order->discount_approval_completed_level
                || ((int) $order->discount_approval_required_level > 0 && $order->discount_approval_status !== 'approved')) {
                throw ValidationException::withMessages([
                    'discount_approval' => 'تا تکمیل تمام مراحل تأیید تخفیف، نهایی‌سازی سفارش فروش مجاز نیست.',
                ]);
            }
            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $order->warehouse_id)
                ->where('status', 'active')
                ->first();

            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'فروش فقط از انبار فعال و متعلق به همین فضای کاری قابل نهایی‌سازی است.',
                ]);
            }

            $warehouseBranchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;
            $lines = DB::table('operations_sales_order_items')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('sale_order_id', $orderId)
                ->orderBy('product_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'سفارش فروش بدون قلم قابل نهایی‌سازی نیست.',
                ]);
            }

            // Lock catalog rows in a stable order so a concurrent deactivation
            // cannot race the active-status check (especially for non-stock services).
            $productIds = $lines->pluck('product_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values();

            $products = DB::table('operations_products')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lockedWarehouseQuery = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $order->warehouse_id)
                ->where('status', 'active');

            if ($warehouseBranchId === null) {
                $lockedWarehouseQuery->whereNull('branch_id');
            } else {
                $lockedWarehouseQuery->where('branch_id', $warehouseBranchId);
            }

            $warehouse = $lockedWarehouseQuery->lockForUpdate()->first();
            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'انبار در زمان نهایی‌سازی فروش غیرفعال شده یا به شعبه دیگری منتقل شده است.',
                ]);
            }

            $minimumMarginPercent = Decimal::add((string) ($order->minimum_margin_percent ?? '0.00'), '0');
            $trackedInventoryLineCount = 0;
            $marginAuditSnapshots = [];
            $trackedProductIds = $products
                ->filter(static fn (object $product): bool => (bool) $product->track_inventory)
                ->keys()
                ->map(static fn ($id): int => (int) $id)
                ->sort()
                ->values();

            // Match reservation/create lock order: catalog rows, stock rows,
            // then reservation rows. This revalidates margin against the
            // current weighted-average inventory cost before the sale posts.
            $stockBalances = $trackedProductIds->isEmpty()
                ? collect()
                : DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('warehouse_id', $order->warehouse_id)
                    ->whereIn('product_id', $trackedProductIds)
                    ->orderBy('product_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('product_id');

            foreach ($lines as $line) {
                $product = $products->get((int) $line->product_id);
                if (! $product || $product->status !== 'active') {
                    throw ValidationException::withMessages([
                        'items' => 'محصول سفارش غیرفعال شده و قابل نهایی‌سازی نیست.',
                    ]);
                }

                if (! $product->track_inventory) {
                    continue;
                }

                $trackedInventoryLineCount++;
                $balance = $stockBalances->get((int) $line->product_id);
                $currentUnitCost = $balance?->average_unit_cost !== null
                    ? Decimal::add((string) $balance->average_unit_cost, '0')
                    : null;
                $currentMarginCurrency = $balance?->valuation_currency !== null
                    ? strtoupper((string) $balance->valuation_currency)
                    : null;

                // Preserve the draft cost snapshot if the balance has since
                // lost its valuation; only a currently valued balance can
                // satisfy a non-zero minimum-margin policy at posting time.
                $unitCostSnapshot = $currentUnitCost
                    ?? ($line->unit_cost_snapshot !== null
                        ? Decimal::add((string) $line->unit_cost_snapshot, '0')
                        : null);
                $marginCurrency = $currentMarginCurrency
                    ?? ($line->margin_currency !== null ? strtoupper((string) $line->margin_currency) : null);
                $grossMarginSnapshot = null;

                if ($unitCostSnapshot !== null && $marginCurrency === strtoupper((string) $order->currency)) {
                    $netUnitPrice = Decimal::multiplyDivide(
                        (string) $line->unit_price,
                        Decimal::subtract('100.00', (string) ($line->discount_percent ?? '0.00')),
                        '100.00',
                    );
                    $grossMarginSnapshot = $this->grossMarginPercent($netUnitPrice, $unitCostSnapshot);
                }

                if (Decimal::compare($minimumMarginPercent, '0') > 0
                    && ($currentUnitCost === null
                        || $currentMarginCurrency !== strtoupper((string) $order->currency)
                        || $grossMarginSnapshot === null
                        || Decimal::compare($grossMarginSnapshot, $minimumMarginPercent) < 0)) {
                    throw ValidationException::withMessages([
                        'minimum_margin_percent' => 'حاشیه سود فعلی یکی از کالاهای سفارش با حداقل سیاست ثبت‌شده سازگار نیست؛ بهای موجودی یا قیمت فروش را بازبینی کنید.',
                    ]);
                }

                DB::table('operations_sales_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('sale_order_id', $orderId)
                    ->where('id', $line->id)
                    ->update([
                        'unit_cost_snapshot' => $unitCostSnapshot,
                        'gross_margin_percent_snapshot' => $grossMarginSnapshot,
                        'margin_currency' => $marginCurrency,
                        'updated_at' => now(),
                    ]);

                $marginAuditSnapshots[] = [
                    'sale_order_item_id' => (int) $line->id,
                    'product_id' => (int) $line->product_id,
                    'gross_margin_percent' => $grossMarginSnapshot,
                    'currency' => $marginCurrency,
                ];
            }

            $stockReservations = DB::table('operations_stock_reservations')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('sale_order_id', $orderId)
                ->where('status', 'reserved')
                ->orderBy('product_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($stockReservations->groupBy('product_id') as $productId => $heldRows) {
                $heldQuantity = '0.0000';
                foreach ($heldRows as $held) {
                    $heldQuantity = Decimal::add($heldQuantity, (string) $held->quantity);
                }

                $balance = DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('warehouse_id', $order->warehouse_id)
                    ->where('product_id', (int) $productId)
                    ->lockForUpdate()
                    ->first();

                if (! $balance || Decimal::compare((string) $balance->reserved_quantity, $heldQuantity) < 0) {
                    throw ValidationException::withMessages([
                        'stock_reservations' => 'رزرو موجودی سفارش با مانده رزروشده انبار سازگار نیست.',
                    ]);
                }

                DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('warehouse_id', $order->warehouse_id)
                    ->where('product_id', (int) $productId)
                    ->update([
                        'reserved_quantity' => Decimal::subtract((string) $balance->reserved_quantity, $heldQuantity),
                        'updated_at' => now(),
                    ]);

                foreach ($heldRows as $held) {
                    DB::table('operations_stock_reservations')
                        ->where('tenant_id', $tenant->id)
                        ->where('workspace_id', $workspace->id)
                        ->where('id', $held->id)
                        ->update(['status' => 'consumed', 'consumed_at' => now(), 'updated_at' => now()]);

                    $eventKey = hash('sha256', 'stock-reservation-consumed:'.$held->id);
                    DB::table('operations_stock_reservation_events')->insert([
                        'tenant_id' => $tenant->id,
                        'workspace_id' => $workspace->id,
                        'reservation_id' => $held->id,
                        'actor_user_id' => $actor->id,
                        'from_status' => 'reserved',
                        'to_status' => 'consumed',
                        'event_key' => 'sale_posted',
                        'idempotency_key' => $eventKey,
                        'payload_hash' => hash('sha256', $eventKey.'|'.$orderId),
                        'occurred_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            foreach ($lines as $line) {
                $product = $products->get((int) $line->product_id);

                if (! $product || $product->status !== 'active') {
                    throw ValidationException::withMessages([
                        'items' => 'محصول سفارش غیرفعال شده و قابل نهایی‌سازی نیست.',
                    ]);
                }

                if ($product->track_inventory) {
                    $movementKey = 'sale:'.$orderId.':'.$line->id;
                    $this->applyStock(
                        $tenant->id,
                        $workspace->id,
                        (int) $line->product_id,
                        (int) $order->warehouse_id,
                        '-'.$line->quantity,
                        $movementKey,
                        $actor->id,
                        'sale',
                        'sale_order',
                        $orderId,
                        null,
                        null,
                        null,
                        $line->entered_quantity !== null ? (string) $line->entered_quantity : (string) $line->quantity,
                        $line->entered_unit_id !== null ? (int) $line->entered_unit_id : (int) $product->unit_id,
                        $line->unit_conversion_factor !== null ? (string) $line->unit_conversion_factor : '1.0000',
                        allowTraceabilityReconciliation: true,
                    );
                    $movementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('idempotency_key', $movementKey)
                        ->value('id');

                    app(InventoryTraceabilityService::class)->allocateOutboundMovementByFefo(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $line->product_id,
                        (int) $order->warehouse_id,
                        $movementId,
                        $actor,
                        'sale',
                    );
                }
            }
            $loyaltyPoints = (int) ($data['loyalty_points_redeemed'] ?? 0);
            if ($loyaltyPoints > 0) {
                app(LoyaltyService::class)->redeemForSale(
                    $workspaceId,
                    $orderId,
                    $actor,
                    $loyaltyPoints,
                    'sale-loyalty-redeem:'.$orderId,
                    null,
                    true,
                );
                $order = DB::table('operations_sales_orders')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('id', $orderId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            if (isset($data['payment_amount'])) {
                $this->assertFinanceWritePermission($workspace->getKey(), $actor);

                if (Decimal::compare((string) $data['payment_amount'], (string) $order->total_amount) > 0) {
                    throw ValidationException::withMessages(['payment_amount' => 'مبلغ دریافتی نمی‌تواند از جمع سفارش بیشتر باشد.']);
                }
            }
            $receivableId = $this->financialDocuments->recordSale(
                $workspace->getKey(),
                $orderId,
                $actor,
                isset($data['payment_amount']) ? (string) $data['payment_amount'] : null,
                isset($data['financial_account_id']) ? (int) $data['financial_account_id'] : null,
                isset($data['exchange_rate']) ? (string) $data['exchange_rate'] : null,
            );
            $journalEntryId = DB::table('financial_receivables')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('id', $receivableId)
                ->value('journal_entry_id');

            DB::table('operations_sales_order_items')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('sale_order_id', $orderId)
                ->whereNotNull('net_weight')
                ->update([
                    'weight_finalized_by' => $actor->getKey(),
                    'weight_finalized_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('id', $orderId)
                ->update([
                    'status' => 'posted',
                    'posted_at' => now(),
                    'ledger_entry_id' => $journalEntryId,
                    'updated_at' => now(),
                ]);

            app(LoyaltyService::class)->awardForPostedSale($workspaceId, $orderId, $actor, true);
            app(WebhookService::class)->queueEvent(
                $workspaceId,
                $actor,
                'sale.posted',
                $orderId,
                [
                    'sale_id' => $orderId,
                    'sale_number' => (string) $order->number,
                    'customer_id' => $order->party_id ? (int) $order->party_id : null,
                    'total_amount' => (string) $order->total_amount,
                    'currency' => (string) $order->currency,
                    'posted_at' => now()->toIso8601String(),
                ],
                true,
            );
            if ($order->party_id) {
                app(SmsService::class)->queueEvent(
                    $workspaceId,
                    (int) $order->party_id,
                    $actor,
                    'sale.posted',
                    $orderId,
                    [
                        'sale_number' => (string) $order->number,
                        'total_amount' => (string) $order->total_amount,
                        'currency' => (string) $order->currency,
                    ],
                    true,
                );
            }

            $valuedMarginSnapshotCount = count(array_filter(
                $marginAuditSnapshots,
                static fn (array $snapshot): bool => $snapshot['gross_margin_percent'] !== null
                    && $snapshot['currency'] !== null,
            ));

            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.sale.posted', 'operations_sale_order', $orderId, [
                'branch_id' => $this->branchIdForWarehouse($tenant->id, $workspace->id, (int) $order->warehouse_id),
                'currency' => (string) $order->currency,
                'gross_total_amount' => (string) ($order->gross_total_amount ?? $order->total_amount),
                'discount_total_amount' => (string) ($order->discount_total_amount ?? '0.0000'),
                'discount_policy_revision' => $order->discount_policy_revision === null
                    ? null
                    : (int) $order->discount_policy_revision,
                'discount_approval_required_level' => (int) ($order->discount_approval_required_level ?? 0),
                'discount_approval_completed_level' => (int) ($order->discount_approval_completed_level ?? 0),
                'discount_approval_status' => (string) ($order->discount_approval_status ?? 'not_required'),
                'minimum_margin_percent' => $minimumMarginPercent,
                'minimum_margin_enforced' => Decimal::compare($minimumMarginPercent, '0') > 0,
                'tracked_inventory_line_count' => $trackedInventoryLineCount,
                'valued_margin_snapshot_count' => $valuedMarginSnapshotCount,
                'unvalued_margin_snapshot_count' => max(0, $trackedInventoryLineCount - $valuedMarginSnapshotCount),
                'margin_snapshots' => $marginAuditSnapshots,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{string, string}
     */
    private function normalizedReturnRequest(array $data): array
    {
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        $reason = trim((string) ($data['reason'] ?? ''));

        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای مرجوعی معتبر نیست.',
            ]);
        }

        if (mb_strlen($reason) < 2 || mb_strlen($reason) > 180) {
            throw ValidationException::withMessages([
                'reason' => 'ثبت دلیل مرجوعی حداقل به دو نویسه نیاز دارد.',
            ]);
        }

        return [$idempotencyKey, $reason];
    }

    /**
     * Hash the complete financial and inventory effect of a return request.
     * Item order is irrelevant, but quantities, reason, actor and any refund
     * account/category/amount are part of the idempotent payload.
     *
     * @param  array<string, mixed>  $data
     */
    private function returnRequestPayloadHash(
        int $orderId,
        User $actor,
        string $reason,
        array $data,
        bool $includeCategory = true,
    ): string {
        $items = array_map(static function (array $item): array {
            $normalized = [
                'order_item_id' => (int) $item['order_item_id'],
                'quantity' => Decimal::add((string) $item['quantity'], '0.0000'),
            ];

            if (isset($item['purchase_receipt_item_id'])) {
                $normalized['purchase_receipt_item_id'] = (int) $item['purchase_receipt_item_id'];
            }

            return $normalized;
        }, $data['items']);

        usort($items, static fn (array $left, array $right): int => $left['order_item_id'] <=> $right['order_item_id']);

        $refundAmount = $data['refund_amount'] ?? null;

        return hash('sha256', json_encode([
            'order_id' => $orderId,
            'actor_id' => (int) $actor->getKey(),
            'reason' => $reason,
            'items' => $items,
            'refund_amount' => $refundAmount === null
                ? null
                : Decimal::add((string) $refundAmount, '0.0000'),
            'financial_account_id' => isset($data['financial_account_id'])
                ? (int) $data['financial_account_id']
                : null,
            'category_id' => $includeCategory && isset($data['category_id'])
                ? (int) $data['category_id']
                : null,
            'supplier_credit_note_payable_id' => isset($data['supplier_credit_note_payable_id'])
                ? (int) $data['supplier_credit_note_payable_id']
                : null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function returnPurchase(int $workspaceId, int $orderId, User $actor, array $data): void
    {
        $hasRefundAmount = array_key_exists('refund_amount', $data)
            && $data['refund_amount'] !== null
            && $data['refund_amount'] !== '';
        $hasRefundAccount = array_key_exists('financial_account_id', $data)
            && $data['financial_account_id'] !== null
            && $data['financial_account_id'] !== '';
        $hasSupplierCreditNote = array_key_exists('supplier_credit_note_payable_id', $data)
            && $data['supplier_credit_note_payable_id'] !== null
            && $data['supplier_credit_note_payable_id'] !== '';

        if ($hasRefundAmount !== $hasRefundAccount) {
            throw ValidationException::withMessages([
                ($hasRefundAmount ? 'financial_account_id' : 'refund_amount') => 'مبلغ و حساب بازپرداخت نقدی باید با هم ارائه شوند.',
            ]);
        }

        if ($hasRefundAmount && $hasSupplierCreditNote) {
            throw ValidationException::withMessages([
                'supplier_credit_note_payable_id' => 'مرجوعی خرید باید فقط از یک مسیر مالی استفاده کند: بازپرداخت نقدی یا اعتبار تأمین‌کننده.',
            ]);
        }

        if ($hasSupplierCreditNote && $hasRefundAccount) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'حساب نقدی/بانکی فقط در مسیر بازپرداخت نقدی مجاز است، نه اعتبار تأمین‌کننده.',
            ]);
        }

        DB::transaction(function () use ($workspaceId, $orderId, $actor, $data, $hasSupplierCreditNote) {
            $this->assertUniqueOrderItemLines($data['items'] ?? []);
            $branchIds = $this->branchIdsForOrder($workspaceId, 'operations_purchase_orders', $orderId) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            [$idempotencyKey, $reason] = $this->normalizedReturnRequest($data);
            $order = DB::table('operations_purchase_orders')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $orderId)->lockForUpdate()->first();
            if (! $order || ! in_array($order->status, ['partially_received', 'received'], true)) {
                throw ValidationException::withMessages(['order' => 'فقط سفارش دریافت‌شده قابل برگشت است.']);
            }

            $requestPayloadHash = $this->returnRequestPayloadHash($orderId, $actor, $reason, $data, false);
            $existingReturn = DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first(['id', 'request_payload_hash']);

            if ($existingReturn) {
                if ($existingReturn->request_payload_hash !== null
                    && hash_equals((string) $existingReturn->request_payload_hash, $requestPayloadHash)) {
                    return;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید قبلاً برای مرجوعی با اطلاعات متفاوت استفاده شده است؛ برای درخواست جدید کلید تازه بسازید.',
                ]);
            }

            $supplierCreditReceiptId = null;
            $supplierCreditReceiptCount = 0;
            if ($hasSupplierCreditNote) {
                $selectedPayable = DB::table('financial_payables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('purchase_order_id', $orderId)
                    ->where('id', (int) $data['supplier_credit_note_payable_id'])
                    ->whereNull('payroll_slip_id')
                    ->whereNotNull('journal_entry_id')
                    ->whereIn('status', ['open', 'partially_paid'])
                    ->lockForUpdate()
                    ->first(['id', 'purchase_receipt_id']);

                if (! $selectedPayable || $selectedPayable->purchase_receipt_id === null) {
                    throw ValidationException::withMessages([
                        'supplier_credit_note_payable_id' => 'برای اعتبار مرجوعی باید پرداختنی قطعی همان سفارش و دارای رسید مشخص انتخاب شود.',
                    ]);
                }

                $selectedReceipt = DB::table('operations_purchase_receipts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('purchase_order_id', $orderId)
                    ->where('id', (int) $selectedPayable->purchase_receipt_id)
                    ->first(['id']);

                if (! $selectedReceipt) {
                    throw ValidationException::withMessages([
                        'supplier_credit_note_payable_id' => 'رسید متصل به پرداختنی انتخاب‌شده متعلق به این سفارش نیست.',
                    ]);
                }

                $supplierCreditReceiptId = (int) $selectedReceipt->id;
                $supplierCreditReceiptCount = DB::table('operations_purchase_receipts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('purchase_order_id', $orderId)
                    ->count();
            }

            $returnId = DB::table('operations_purchase_returns')->insertGetId([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'purchase_order_id' => $orderId,
                'idempotency_key' => $idempotencyKey,
                'request_payload_hash' => $requestPayloadHash,
                'reason' => $reason,
                'created_by' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $returnTotal = '0.0000';
            $returnLedgerEntryId = null;
            foreach ($data['items'] as $line) {
                $item = DB::table('operations_purchase_order_items')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('purchase_order_id', $orderId)->where('id', $line['order_item_id'])->lockForUpdate()->first();
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'قلم سفارش معتبر نیست.']);
                }

                $purchaseReceiptItemId = null;
                if ($supplierCreditReceiptId !== null) {
                    $receiptItemCandidates = DB::table('operations_purchase_receipt_items')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('receipt_id', $supplierCreditReceiptId)
                        ->where('purchase_order_item_id', (int) $item->id)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get(['id', 'quantity']);

                    $requestedReceiptItemId = $line['purchase_receipt_item_id'] ?? null;
                    if ($requestedReceiptItemId !== null && $requestedReceiptItemId !== '') {
                        $requestedReceiptItemId = filter_var($requestedReceiptItemId, FILTER_VALIDATE_INT);
                        if ($requestedReceiptItemId === false || $requestedReceiptItemId < 1) {
                            throw ValidationException::withMessages([
                                'items' => 'شناسه ریزقلم رسید برای تخصیص اعتبار تأمین‌کننده معتبر نیست.',
                            ]);
                        }
                        $receiptItem = $receiptItemCandidates->firstWhere('id', $requestedReceiptItemId);
                    } else {
                        $receiptItem = $receiptItemCandidates->count() === 1
                            ? $receiptItemCandidates->first()
                            : null;
                    }

                    if ($receiptItem === null) {
                        throw ValidationException::withMessages([
                            'items' => 'هر قلم اعتبار تأمین‌کننده باید به یک ریزقلم یکتای رسید انتخاب‌شده تخصیص یابد.',
                        ]);
                    }

                    $legacyReturnQuantities = DB::table('operations_purchase_return_items as previous_items')
                        ->join('operations_purchase_returns as previous_returns', function ($join): void {
                            $join->on('previous_returns.id', '=', 'previous_items.purchase_return_id')
                                ->on('previous_returns.tenant_id', '=', 'previous_items.tenant_id')
                                ->on('previous_returns.workspace_id', '=', 'previous_items.workspace_id');
                        })
                        ->where('previous_items.tenant_id', $tenant->getKey())
                        ->where('previous_items.workspace_id', $workspace->getKey())
                        ->where('previous_returns.purchase_order_id', $orderId)
                        ->where('previous_items.purchase_order_item_id', (int) $item->id)
                        ->whereNull('previous_items.purchase_receipt_item_id')
                        ->orderBy('previous_items.id')
                        ->pluck('previous_items.quantity');

                    if ($legacyReturnQuantities->isNotEmpty()
                        && ($supplierCreditReceiptCount > 1 || $receiptItemCandidates->count() > 1)) {
                        throw ValidationException::withMessages([
                            'items' => 'مرجوعی‌های قدیمی این قلم به رسید مشخصی متصل نیستند؛ تخصیص جدید تا تعیین تکلیف سابقه مبهم مجاز نیست.',
                        ]);
                    }

                    $allocatedReturnQuantities = DB::table('operations_purchase_return_items')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('purchase_receipt_item_id', (int) $receiptItem->id)
                        ->orderBy('id')
                        ->pluck('quantity');

                    $alreadyReturnedFromReceipt = $this->sumDecimalValues($allocatedReturnQuantities);
                    if ($supplierCreditReceiptCount === 1 && $receiptItemCandidates->count() === 1) {
                        $alreadyReturnedFromReceipt = Decimal::add(
                            $alreadyReturnedFromReceipt,
                            $this->sumDecimalValues($legacyReturnQuantities),
                        );
                    }

                    $receiptAvailable = Decimal::compare((string) $receiptItem->quantity, $alreadyReturnedFromReceipt) > 0
                        ? Decimal::subtract((string) $receiptItem->quantity, $alreadyReturnedFromReceipt)
                        : '0.0000';

                    if (Decimal::compare((string) $line['quantity'], $receiptAvailable) > 0) {
                        throw ValidationException::withMessages([
                            'quantity' => 'مقدار مرجوعی از مانده همین ریزقلم رسید انتخاب‌شده بیشتر است.',
                        ]);
                    }

                    $purchaseReceiptItemId = (int) $receiptItem->id;
                } elseif (isset($line['purchase_receipt_item_id'])) {
                    throw ValidationException::withMessages([
                        'items' => 'تخصیص ریزقلم رسید فقط همراه با انتخاب پرداختنی اعتبار تأمین‌کننده مجاز است.',
                    ]);
                }

                $received = $this->sumDecimalValues(
                    DB::table('operations_purchase_receipt_items')
                        ->where('tenant_id', $tenant->id)
                        ->where('workspace_id', $workspace->id)
                        ->where('purchase_order_item_id', $item->id)
                        ->orderBy('id')
                        ->pluck('quantity'),
                );
                $available = Decimal::subtract((string) $received, (string) $item->returned_quantity);
                if (Decimal::compare((string) $line['quantity'], $available) > 0) {
                    throw ValidationException::withMessages(['quantity' => 'مقدار برگشت از مقدار دریافت‌شده باقی‌مانده بیشتر است.']);
                }
                $returnTotal = Decimal::add($returnTotal, Decimal::multiply((string) $line['quantity'], (string) $item->unit_price));
                $product = DB::table('operations_products')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $item->product_id)->first();
                if ($product->track_inventory) {
                    $movementKey = hash('sha256', $idempotencyKey.':'.$item->id);
                    $this->applyStock(
                        $tenant->id, $workspace->id, (int) $item->product_id, (int) $order->warehouse_id,
                        '-'.$line['quantity'], $movementKey, $actor->id,
                        'purchase_return', 'purchase_return', $returnId, $reason, null, null,
                        (string) $line['quantity'], $product->unit_id !== null ? (int) $product->unit_id : null, '1.0000000000',
                        allowTraceabilityReconciliation: true,
                    );
                    $movementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('idempotency_key', $movementKey)
                        ->value('id');

                    app(InventoryTraceabilityService::class)->allocateOutboundMovementByFefo(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $item->product_id,
                        (int) $order->warehouse_id,
                        $movementId,
                        $actor,
                        'purchase_return',
                    );
                }
                DB::table('operations_purchase_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('purchase_order_id', $orderId)
                    ->where('id', $item->id)
                    ->update(['returned_quantity' => Decimal::add((string) $item->returned_quantity, (string) $line['quantity']), 'updated_at' => now()]);
                DB::table('operations_purchase_return_items')->insert([
                    'tenant_id' => $tenant->id,
                    'workspace_id' => $workspace->id,
                    'purchase_return_id' => $returnId,
                    'purchase_order_item_id' => $item->id,
                    'purchase_receipt_item_id' => $purchaseReceiptItemId,
                    'quantity' => $line['quantity'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            if (isset($data['refund_amount'])) {
                $returnLedgerEntryId = $this->financialDocuments->postPurchaseReturnCashRefund(
                    (int) $workspace->getKey(),
                    $orderId,
                    $returnId,
                    (int) $data['financial_account_id'],
                    (string) $data['refund_amount'],
                    $actor,
                );
            } elseif (isset($data['supplier_credit_note_payable_id'])) {
                $returnLedgerEntryId = $this->financialDocuments->postPurchaseReturnSupplierCreditNote(
                    (int) $workspace->getKey(),
                    $orderId,
                    $returnId,
                    (int) $data['supplier_credit_note_payable_id'],
                    $reason,
                    $actor,
                );
            }
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.purchase.returned', 'operations_purchase_return', $returnId, [
                'branch_id' => $this->branchIdForWarehouse($tenant->id, $workspace->id, (int) $order->warehouse_id),
                'return_amount' => $returnTotal,
                'currency' => (string) $order->currency,
                'item_count' => count($data['items']),
                'has_financial_entry' => isset($data['refund_amount']) || isset($data['supplier_credit_note_payable_id']),
                'financial_entry_id' => $returnLedgerEntryId,
            ]);
        });
    }

    public function returnSale(int $workspaceId, int $orderId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $orderId, $actor, $data) {
            $this->assertUniqueOrderItemLines($data['items'] ?? []);
            $branchIds = $this->branchIdsForOrder($workspaceId, 'operations_sales_orders', $orderId) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            [$idempotencyKey, $reason] = $this->normalizedReturnRequest($data);
            $order = DB::table('operations_sales_orders')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $orderId)->lockForUpdate()->first();
            if (! $order || $order->status !== 'posted') {
                throw ValidationException::withMessages(['order' => 'فقط فروش نهایی‌شده قابل برگشت است.']);
            }

            // Preserve any order-level loyalty discount when returning individual
            // items. The total discount is allocated proportionally across the
            // cumulative returned net subtotal, with the final return receiving
            // the exact remaining fraction.
            $originalReturnableSubtotal = '0.0000';
            $originalSaleItems = DB::table('operations_sales_order_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $orderId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['quantity', 'unit_price', 'discount_amount']);

            foreach ($originalSaleItems as $originalItem) {
                $originalReturnableSubtotal = Decimal::add(
                    $originalReturnableSubtotal,
                    Decimal::subtract(
                        Decimal::multiply((string) $originalItem->quantity, (string) $originalItem->unit_price),
                        (string) ($originalItem->discount_amount ?? '0.0000'),
                    ),
                );
            }

            $previousReturnableSubtotal = '0.0000';
            $previousReturnedItems = DB::table('operations_sales_return_items as return_items')
                ->join('operations_sales_returns as returns', function ($join): void {
                    $join->on('returns.id', '=', 'return_items.sale_return_id')
                        ->on('returns.tenant_id', '=', 'return_items.tenant_id')
                        ->on('returns.workspace_id', '=', 'return_items.workspace_id');
                })
                ->join('operations_sales_order_items as order_items', function ($join): void {
                    $join->on('order_items.id', '=', 'return_items.sale_order_item_id')
                        ->on('order_items.tenant_id', '=', 'return_items.tenant_id')
                        ->on('order_items.workspace_id', '=', 'return_items.workspace_id');
                })
                ->where('return_items.tenant_id', $tenant->getKey())
                ->where('return_items.workspace_id', $workspace->getKey())
                ->where('returns.sale_order_id', $orderId)
                ->orderBy('return_items.id')
                ->get([
                    'return_items.quantity',
                    'return_items.discount_amount',
                    'order_items.unit_price',
                ]);

            foreach ($previousReturnedItems as $previousItem) {
                $previousReturnableSubtotal = Decimal::add(
                    $previousReturnableSubtotal,
                    Decimal::subtract(
                        Decimal::multiply((string) $previousItem->quantity, (string) $previousItem->unit_price),
                        (string) $previousItem->discount_amount,
                    ),
                );
            }

            $orderLevelDiscount = Decimal::add(
                '0.0000',
                (string) ($order->loyalty_discount_amount ?? '0.0000'),
            );
            $previousOrderDiscountAllocation = $this->sumDecimalValues(
                DB::table('operations_sales_returns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('sale_order_id', $orderId)
                    ->orderBy('id')
                    ->pluck('order_discount_amount'),
            );

            if (Decimal::compare($previousOrderDiscountAllocation, $orderLevelDiscount) > 0) {
                throw ValidationException::withMessages([
                    'order_discount' => 'تخصیص تخفیف سفارش از تخفیف ثبت‌شده بیشتر است؛ مرجوعی متوقف شد.',
                ]);
            }

            $requestPayloadHash = $this->returnRequestPayloadHash($orderId, $actor, $reason, $data);
            $existingReturn = DB::table('operations_sales_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first(['id', 'request_payload_hash']);

            if ($existingReturn) {
                if ($existingReturn->request_payload_hash !== null
                    && hash_equals((string) $existingReturn->request_payload_hash, $requestPayloadHash)) {
                    return;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید قبلاً برای مرجوعی با اطلاعات متفاوت استفاده شده است؛ برای درخواست جدید کلید تازه بسازید.',
                ]);
            }

            $returnId = DB::table('operations_sales_returns')->insertGetId([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'sale_order_id' => $orderId,
                'idempotency_key' => $idempotencyKey,
                'request_payload_hash' => $requestPayloadHash,
                'reason' => $reason,
                'created_by' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $returnTotal = '0.0000';
            $returnLedgerEntryId = null;
            foreach ($data['items'] as $line) {
                $item = DB::table('operations_sales_order_items')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('sale_order_id', $orderId)->where('id', $line['order_item_id'])->lockForUpdate()->first();
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'قلم فروش معتبر نیست.']);
                }
                $available = Decimal::subtract((string) $item->quantity, (string) $item->returned_quantity);
                if (Decimal::compare((string) $line['quantity'], $available) > 0) {
                    throw ValidationException::withMessages(['quantity' => 'مقدار برگشت از مقدار فروخته‌شده باقی‌مانده بیشتر است.']);
                }
                $grossReturnAmount = Decimal::multiply(
                    (string) $line['quantity'],
                    (string) $item->unit_price,
                );
                $originalDiscountAmount = (string) ($item->discount_amount ?? '0.0000');
                $alreadyReturnedDiscount = $this->sumDecimalValues(
                    DB::table('operations_sales_return_items as return_items')
                        ->join('operations_sales_returns as returns', function ($join): void {
                            $join->on('returns.id', '=', 'return_items.sale_return_id')
                                ->on('returns.tenant_id', '=', 'return_items.tenant_id')
                                ->on('returns.workspace_id', '=', 'return_items.workspace_id');
                        })
                        ->where('return_items.tenant_id', $tenant->getKey())
                        ->where('return_items.workspace_id', $workspace->getKey())
                        ->where('return_items.sale_order_item_id', $item->id)
                        ->where('returns.sale_order_id', $orderId)
                        ->orderBy('return_items.id')
                        ->pluck('return_items.discount_amount'),
                );
                $remainingDiscountAmount = Decimal::subtract(
                    $originalDiscountAmount,
                    $alreadyReturnedDiscount,
                );
                $remainingQuantity = $available;
                $returnDiscountAmount = Decimal::compare((string) $line['quantity'], $remainingQuantity) === 0
                    ? $remainingDiscountAmount
                    : Decimal::multiplyDivide(
                        $originalDiscountAmount,
                        (string) $line['quantity'],
                        (string) $item->quantity,
                    );

                if (Decimal::compare($returnDiscountAmount, $remainingDiscountAmount) > 0) {
                    $returnDiscountAmount = $remainingDiscountAmount;
                }

                $netReturnAmount = Decimal::subtract($grossReturnAmount, $returnDiscountAmount);
                if (Decimal::compare($netReturnAmount, '0') < 0) {
                    throw ValidationException::withMessages([
                        'refund_amount' => 'تخصیص تخفیف مرجوعی از ارزش ناخالص قلم بیشتر است.',
                    ]);
                }

                $returnTotal = Decimal::add($returnTotal, $netReturnAmount);
                $product = DB::table('operations_products')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $item->product_id)->first();
                $traceabilityOriginalMovementId = null;
                $traceabilityReturnMovementId = null;
                if ($product->track_inventory) {
                    $originalSaleMovement = DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('type', 'sale')
                        ->where('reference_type', 'sale_order')
                        ->where('reference_id', $orderId)
                        ->where('product_id', $item->product_id)
                        ->where('warehouse_id', $order->warehouse_id)
                        ->where('idempotency_key', 'sale:'.$orderId.':'.$item->id)
                        ->first([
                            'id',
                            'quantity',
                            'unit_cost',
                            'total_cost',
                            'valuation_currency',
                        ]);

                    if (! $originalSaleMovement
                        || Decimal::compare(
                            (string) $originalSaleMovement->quantity,
                            '-'.(string) $item->quantity,
                        ) !== 0
                        || $originalSaleMovement->unit_cost === null
                        || $originalSaleMovement->total_cost === null
                        || $originalSaleMovement->valuation_currency === null
                        || Decimal::compare((string) $originalSaleMovement->unit_cost, '0') <= 0
                        || Decimal::compare((string) $originalSaleMovement->total_cost, '0') <= 0
                        || Decimal::compare(
                            (string) $originalSaleMovement->total_cost,
                            Decimal::multiply((string) $item->quantity, (string) $originalSaleMovement->unit_cost),
                        ) !== 0) {
                        throw ValidationException::withMessages([
                            'inventory_cost' => 'برای مرجوعی کالای انباری، Snapshot معتبر بهای خروج اصلی لازم است؛ مرجوعی بدون بهای تاریخی انجام نمی‌شود.',
                        ]);
                    }

                    $traceabilityOriginalMovementId = (int) $originalSaleMovement->id;
                    $returnMovementKey = hash('sha256', $idempotencyKey.':'.$item->id);
                    $this->applyStock(
                        $tenant->id, $workspace->id, (int) $item->product_id, (int) $order->warehouse_id,
                        (string) $line['quantity'], $returnMovementKey,
                        $actor->id, 'sale_return', 'sale_return', $returnId, null,
                        (string) $originalSaleMovement->unit_cost,
                        (string) $originalSaleMovement->valuation_currency,
                        (string) $line['quantity'],
                        $product->unit_id !== null ? (int) $product->unit_id : null,
                        '1.0000000000',
                        allowTraceabilityInflow: true,
                    );
                    $traceabilityReturnMovementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('idempotency_key', $returnMovementKey)
                        ->value('id');
                }
                if ($traceabilityOriginalMovementId !== null && $traceabilityReturnMovementId !== null) {
                    app(InventoryTraceabilityService::class)->restoreSaleReturnMovement(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $item->product_id,
                        (int) $order->warehouse_id,
                        $orderId,
                        (int) $item->id,
                        $traceabilityOriginalMovementId,
                        $returnId,
                        $traceabilityReturnMovementId,
                        $actor,
                    );
                }
                DB::table('operations_sales_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('sale_order_id', $orderId)
                    ->where('id', $item->id)
                    ->update(['returned_quantity' => Decimal::add((string) $item->returned_quantity, (string) $line['quantity']), 'updated_at' => now()]);
                DB::table('operations_sales_return_items')->insert([
                    'tenant_id' => $tenant->id,
                    'workspace_id' => $workspace->id,
                    'sale_return_id' => $returnId,
                    'sale_order_item_id' => $item->id,
                    'quantity' => $line['quantity'],
                    'discount_amount' => $returnDiscountAmount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $currentOrderDiscountAllocation = '0.0000';
            if (Decimal::compare($orderLevelDiscount, '0') > 0) {
                if (Decimal::compare($originalReturnableSubtotal, '0') <= 0) {
                    throw ValidationException::withMessages([
                        'order_discount' => 'مبنای تخصیص تخفیف سطح سفارش معتبر نیست.',
                    ]);
                }

                $cumulativeReturnedSubtotal = Decimal::add(
                    $previousReturnableSubtotal,
                    $returnTotal,
                );
                if (Decimal::compare($cumulativeReturnedSubtotal, $originalReturnableSubtotal) >= 0) {
                    $targetOrderDiscountAllocation = $orderLevelDiscount;
                } else {
                    $targetOrderDiscountAllocation = Decimal::multiplyDivide(
                        $orderLevelDiscount,
                        $cumulativeReturnedSubtotal,
                        $originalReturnableSubtotal,
                    );
                }

                $currentOrderDiscountAllocation = Decimal::subtract(
                    $targetOrderDiscountAllocation,
                    $previousOrderDiscountAllocation,
                );
                if (Decimal::compare($currentOrderDiscountAllocation, '0') < 0) {
                    throw ValidationException::withMessages([
                        'order_discount' => 'تخصیص تخفیف مرجوعی با سابقه مرجوعی‌های قبلی سازگار نیست.',
                    ]);
                }

                $remainingOrderDiscount = Decimal::subtract(
                    $orderLevelDiscount,
                    $previousOrderDiscountAllocation,
                );
                if (Decimal::compare($currentOrderDiscountAllocation, $remainingOrderDiscount) > 0) {
                    $currentOrderDiscountAllocation = $remainingOrderDiscount;
                }

                if (Decimal::compare($currentOrderDiscountAllocation, $returnTotal) > 0) {
                    throw ValidationException::withMessages([
                        'order_discount' => 'تخفیف تخصیص‌یافته از ارزش اقلام مرجوعی بیشتر است.',
                    ]);
                }

                $returnTotal = Decimal::subtract($returnTotal, $currentOrderDiscountAllocation);
                DB::table('operations_sales_returns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $returnId)
                    ->update([
                        'order_discount_amount' => $currentOrderDiscountAllocation,
                        'updated_at' => now(),
                    ]);
            }

            if (Decimal::compare($returnTotal, '0') <= 0) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'ارزش خالص مرجوعی پس از تخصیص تخفیف باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $hasOriginalCostJournal = DB::table('operations_inventory_cost_journal_links')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('source_type', 'sale_cogs')
                ->where('source_id', $orderId)
                ->exists();
            $hasReturnedStock = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('type', 'sale_return')
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $returnId)
                ->exists();

            if ($hasOriginalCostJournal && $hasReturnedStock) {
                $this->financialDocuments->recordSaleReturnInventoryCost(
                    $workspace->getKey(),
                    $orderId,
                    $returnId,
                    $actor,
                );
            }

            $returnLedgerEntryId = $this->financialDocuments->recordSaleReturnCreditNote(
                (int) $workspace->getKey(),
                $orderId,
                (int) $returnId,
                $actor,
                $returnTotal,
                isset($data['refund_amount']) ? (string) $data['refund_amount'] : null,
                isset($data['financial_account_id']) ? (int) $data['financial_account_id'] : null,
                $reason,
            );

            if ($returnLedgerEntryId !== null) {
                DB::table('operations_sales_returns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $returnId)
                    ->update(['ledger_entry_id' => $returnLedgerEntryId]);
            }

            app(LoyaltyService::class)->reverseForSaleReturn(
                $workspaceId,
                $orderId,
                $returnId,
                $returnTotal,
                $actor,
                true,
            );
            app(WebhookService::class)->queueEvent(
                $workspaceId,
                $actor,
                'sale.returned',
                $returnId,
                [
                    'sale_id' => $orderId,
                    'sale_number' => (string) $order->number,
                    'return_id' => $returnId,
                    'customer_id' => $order->party_id ? (int) $order->party_id : null,
                    'return_amount' => (string) $returnTotal,
                    'currency' => (string) $order->currency,
                    'has_financial_entry' => $returnLedgerEntryId !== null,
                    'returned_at' => now()->toIso8601String(),
                ],
                true,
            );
            if ($order->party_id) {
                app(SmsService::class)->queueEvent(
                    $workspaceId,
                    (int) $order->party_id,
                    $actor,
                    'sale.returned',
                    $returnId,
                    [
                        'sale_number' => (string) $order->number,
                        'return_id' => $returnId,
                        'return_amount' => (string) $returnTotal,
                        'currency' => (string) $order->currency,
                    ],
                    true,
                );
            }

            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.sale.returned', 'operations_sales_return', $returnId, [
                'branch_id' => $this->branchIdForWarehouse($tenant->id, $workspace->id, (int) $order->warehouse_id),
                'return_amount' => $returnTotal,
                'currency' => (string) $order->currency,
                'item_count' => count($data['items']),
                'has_financial_entry' => $returnLedgerEntryId !== null,
                'financial_entry_id' => $returnLedgerEntryId,
            ]);
        });
    }

    public function openShift(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data) {
            $this->lockWorkspaceForFinanceOperation($workspaceId);
            $this->assertFinanceWritePermission($workspaceId, $actor);
            $branchIds = ! empty($data['branch_id']) ? [(int) $data['branch_id']] : [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('id', $data['financial_account_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! empty($data['branch_id']) && ! DB::table('branches')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('id', $data['branch_id'])
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه صندوق معتبر نیست.']);
            }

            if (! $account) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب مالی فعال و معتبر نیست.']);
            }

            if ($account->branch_id !== null
                && (int) $account->branch_id !== (int) ($data['branch_id'] ?? 0)) {
                throw ValidationException::withMessages(['branch_id' => 'حساب صندوق به شعبه دیگری متصل است.']);
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode']);

            if (! $organization) {
                throw ValidationException::withMessages(['workspace' => 'تنظیمات مالی سازمان یافت نشد.']);
            }

            $currencyPolicy = app(CurrencyPolicy::class);
            $baseCurrency = $currencyPolicy->assertCurrency((string) $organization->currency);
            $accountCurrency = $currencyPolicy->assertCurrency((string) $account->currency);

            if ((string) $account->type !== 'cash' || $accountCurrency !== $baseCurrency) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'برای شیفت صندوق، حساب فعال از نوع نقدی با ارز مبنای سازمان انتخاب کنید تا تطبیق دفترکل دقیق و بدون اختلاط ارز انجام شود.',
                ]);
            }

            $openingInput = $data['opening_amount'] ?? null;
            if (! is_string($openingInput) && ! is_int($openingInput)) {
                throw ValidationException::withMessages(['opening_amount' => 'موجودی آغازین باید مبلغ عددی دقیق باشد.']);
            }

            $openingAmount = $currencyPolicy->normalize(
                (string) $openingInput,
                (int) $organization->currency_precision,
                (string) $organization->rounding_mode,
            );

            if (Decimal::compare($openingAmount, '0.0000') < 0) {
                throw ValidationException::withMessages([
                    'opening_amount' => 'موجودی آغازین شیفت صندوق نمی‌تواند منفی باشد.',
                ]);
            }

            if (Decimal::compare((string) $openingInput, $openingAmount) !== 0) {
                throw ValidationException::withMessages([
                    'opening_amount' => 'موجودی آغازین با دقت مجاز ارز مبنا وارد شود؛ سیستم مبلغ را خودکار گرد نمی‌کند.',
                ]);
            }

            $exists = DB::table('operations_cash_shifts')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('financial_account_id', $account->id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages(['financial_account_id' => 'برای این حساب صندوق شیفت باز وجود دارد.']);
            }

            $id = DB::table('operations_cash_shifts')->insertGetId([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'branch_id' => $data['branch_id'] ?? null,
                'financial_account_id' => $account->id,
                'opened_by' => $actor->id,
                'opening_amount' => $openingAmount,
                'status' => 'open',
                'opened_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.cash_shift.opened', 'operations_cash_shift', $id, [
                'branch_id' => isset($data['branch_id']) ? (int) $data['branch_id'] : null,
                'opening_amount' => $openingAmount,
                'currency' => $baseCurrency,
            ]);

            return $id;
        });
    }

    public function cashMovement(int $workspaceId, int $shiftId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $shiftId, $actor, $data) {
            $this->lockWorkspaceForFinanceOperation($workspaceId);
            $this->assertFinanceWritePermission($workspaceId, $actor);

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای گردش صندوق معتبر نیست.',
                ]);
            }
            $tenantForShift = $this->currentTenant->require();
            $shiftBranchIds = DB::table('operations_cash_shifts')
                ->where('tenant_id', $tenantForShift->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $shiftId)
                ->value('branch_id');
            $branchIds = $shiftBranchIds !== null ? [(int) $shiftBranchIds] : [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $shift = DB::table('operations_cash_shifts')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $shiftId)->lockForUpdate()->first();
            if (! $shift) {
                throw ValidationException::withMessages(['shift' => 'شیفت صندوق معتبر نیست.']);
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode']);

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $shift->financial_account_id)
                ->lockForUpdate()
                ->first(['id', 'type', 'currency', 'branch_id', 'is_active']);

            if (! $organization || ! $account) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب نقدی یا تنظیمات مالی سازمان دیگر فعال و معتبر نیست.',
                ]);
            }

            $currencyPolicy = app(CurrencyPolicy::class);
            $baseCurrency = $currencyPolicy->assertCurrency((string) $organization->currency);
            $accountCurrency = $currencyPolicy->assertCurrency((string) $account->currency);
            $requestCurrency = $currencyPolicy->assertCurrency((string) ($data['currency'] ?? ''));

            if ((string) $account->type !== 'cash'
                || $accountCurrency !== $baseCurrency
                || $requestCurrency !== $baseCurrency
                || (int) $account->id !== (int) $shift->financial_account_id
                || ($account->branch_id !== null
                    && (int) $account->branch_id !== (int) ($shift->branch_id ?? 0))) {
                throw ValidationException::withMessages([
                    'currency' => 'گردش شیفت فقط با حساب نقدی فعال و ارز مبنای همان Workspace و شعبه مجاز است.',
                ]);
            }

            $amountInput = $data['amount'] ?? null;
            if (! is_string($amountInput) && ! is_int($amountInput)) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ گردش صندوق باید به‌صورت رشته عددی دقیق ارسال شود.',
                ]);
            }

            $amount = $currencyPolicy->normalize(
                (string) $amountInput,
                (int) $organization->currency_precision,
                (string) $organization->rounding_mode,
            );

            if (Decimal::compare((string) $amountInput, $amount) !== 0
                || Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ گردش باید مثبت و با دقت مجاز ارز مبنای سازمان سازگار باشد؛ گردکردن خودکار مجاز نیست.',
                ]);
            }

            $direction = $data['direction'] ?? null;
            if (! in_array($direction, ['in', 'out'], true)) {
                throw ValidationException::withMessages([
                    'direction' => 'جهت گردش صندوق باید دریافت یا پرداخت باشد.',
                ]);
            }

            $reasonInput = $data['reason'] ?? null;
            if ($reasonInput !== null && ! is_string($reasonInput)) {
                throw ValidationException::withMessages([
                    'reason' => 'شرح گردش صندوق باید متن معتبر باشد.',
                ]);
            }

            $reason = trim((string) ($reasonInput ?? ''));
            if (mb_strlen($reason) > 180) {
                throw ValidationException::withMessages([
                    'reason' => 'شرح گردش صندوق نباید بیشتر از ۱۸۰ نویسه باشد.',
                ]);
            }

            $existingMovement = DB::table('operations_cash_movements')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingMovement) {
                $categoryMatches = DB::table('ledger_lines')
                    ->where('tenant_id', $tenant->id)
                    ->where('workspace_id', $workspace->id)
                    ->where('ledger_entry_id', $existingMovement->ledger_entry_id)
                    ->where('category_id', (int) ($data['category_id'] ?? 0))
                    ->exists();
                $sameRequest = (int) $existingMovement->shift_id === $shiftId
                    && (int) $existingMovement->created_by === (int) $actor->getKey()
                    && (string) $existingMovement->direction === $direction
                    && Decimal::compare((string) $existingMovement->amount, $amount) === 0
                    && (string) ($existingMovement->reason ?? '') === $reason
                    && $categoryMatches;

                if ($sameRequest) {
                    return;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'این شناسه برای گردش صندوق با اطلاعات متفاوت قبلاً استفاده شده است.',
                ]);
            }

            if ($shift->status !== 'open') {
                throw ValidationException::withMessages(['shift' => 'شیفت صندوق بسته شده است و گردش جدید نمی‌پذیرد.']);
            }

            if (! (bool) $account->is_active) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب صندوق غیرفعال است و گردش جدید نمی‌پذیرد.',
                ]);
            }

            $isIncome = $direction === 'in';
            $ledger = $this->financialTransactions->execute($workspace, $actor, [
                'type' => $isIncome ? 'income' : 'expense', 'amount' => $amount,
                'currency' => $baseCurrency, 'financial_account_id' => $shift->financial_account_id,
                'category_id' => $data['category_id'], 'branch_id' => $shift->branch_id,
                'description' => $reason !== '' ? $reason : null, 'occurred_at' => now(),
                'idempotency_key' => hash('sha256', 'operations.cash-movement:'.$idempotencyKey),
            ]);
            try {
                DB::table('operations_cash_movements')->insert([
                    'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'shift_id' => $shiftId,
                    'ledger_entry_id' => $ledger->id, 'direction' => $direction, 'amount' => $amount, 'reason' => $reason !== '' ? $reason : null,
                    'idempotency_key' => $idempotencyKey, 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } catch (QueryException $exception) {
                $duplicateCashMovementKey = $exception->getCode() === '23000'
                    && (int) ($exception->errorInfo[1] ?? 0) === 1062
                    && str_contains($exception->getMessage(), 'ops_cash_movements_idempotency_unique');

                if (! $duplicateCashMovementKey) {
                    throw $exception;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'این پرداخت قبلاً ثبت شده است.',
                ]);
            }
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.cash_movement.recorded', 'operations_cash_shift', $shiftId, [
                'branch_id' => $shift->branch_id === null ? null : (int) $shift->branch_id,
                'direction' => $direction,
            ]);
        });
    }

    /**
     * Sum persisted decimal strings through Decimal rather than a database
     * DECIMAL SUM that SQLite may coerce to binary floating point.
     *
     * @param iterable<mixed> $values
     */
    private function sumDecimalValues(iterable $values): string
    {
        $total = '0.0000';

        foreach ($values as $value) {
            $total = Decimal::add($total, (string) $value);
        }

        return $total;
    }

    public function closeShift(int $workspaceId, int $shiftId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $shiftId, $actor, $data) {
            // Use Workspace-first locking before the first consistent read so
            // MySQL REPEATABLE READ cannot freeze a snapshot ahead of a
            // concurrent cash movement that committed while this lock waited.
            $this->lockWorkspaceForFinanceOperation($workspaceId);
            $this->assertFinanceWritePermission($workspaceId, $actor);
            $tenantForShift = $this->currentTenant->require();
            $shiftBranchIds = DB::table('operations_cash_shifts')
                ->where('tenant_id', $tenantForShift->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $shiftId)
                ->value('branch_id');
            $branchIds = $shiftBranchIds !== null ? [(int) $shiftBranchIds] : [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $shift = DB::table('operations_cash_shifts')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('id', $shiftId)
                ->lockForUpdate()
                ->first();

            if (! $shift || $shift->status !== 'open') {
                throw ValidationException::withMessages(['shift' => 'این شیفت قبلاً بسته شده است.']);
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode']);

            if (! $organization) {
                throw ValidationException::withMessages(['workspace' => 'تنظیمات مالی سازمان یافت نشد.']);
            }

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $shift->financial_account_id)
                ->lockForUpdate()
                ->first(['id', 'type', 'currency', 'branch_id']);

            $currencyPolicy = app(CurrencyPolicy::class);
            $baseCurrency = $currencyPolicy->assertCurrency((string) $organization->currency);
            $accountCurrency = $account
                ? $currencyPolicy->assertCurrency((string) $account->currency)
                : '';

            if (! $account || (string) $account->type !== 'cash' || $accountCurrency !== $baseCurrency) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب نقدی شیفت باید همچنان متعلق به همین Workspace و دارای ارز مبنای سازمان باشد؛ تطبیق حساب ارزی از این گردش پشتیبانی نمی‌شود.',
                ]);
            }

            if ($account->branch_id !== null
                && (int) $account->branch_id !== (int) ($shift->branch_id ?? 0)) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه حساب صندوق با شعبه شیفت یکسان نیست.',
                ]);
            }

            $closingInput = $data['closing_amount'] ?? null;
            if (! is_string($closingInput) && ! is_int($closingInput)) {
                throw ValidationException::withMessages(['closing_amount' => 'موجودی پایان باید مبلغ عددی دقیق باشد.']);
            }

            $closingAmount = $currencyPolicy->normalize(
                (string) $closingInput,
                (int) $organization->currency_precision,
                (string) $organization->rounding_mode,
            );

            if (Decimal::compare($closingAmount, '0.0000') < 0) {
                throw ValidationException::withMessages([
                    'closing_amount' => 'موجودی شمارش‌شده پایان شیفت نمی‌تواند منفی باشد.',
                ]);
            }

            if (Decimal::compare((string) $closingInput, $closingAmount) !== 0) {
                throw ValidationException::withMessages([
                    'closing_amount' => 'موجودی پایان با دقت مجاز ارز مبنا وارد شود؛ سیستم مبلغ را خودکار گرد نمی‌کند.',
                ]);
            }

            $reasonInput = $data['discrepancy_reason'] ?? null;
            if ($reasonInput !== null && ! is_string($reasonInput)) {
                throw ValidationException::withMessages(['discrepancy_reason' => 'شرح مغایرت باید متن معتبر باشد.']);
            }

            $reason = trim((string) ($reasonInput ?? ''));
            if ($reason !== '' && (mb_strlen($reason) < 10 || mb_strlen($reason) > 500)) {
                throw ValidationException::withMessages([
                    'discrepancy_reason' => 'شرح مغایرت باید بین ۱۰ تا ۵۰۰ نویسه باشد.',
                ]);
            }

            // Serialize legacy account transactions and advanced journal postings
            // against the account's mapped chart-of-accounts row before the snapshot.
            DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('financial_account_id', $account->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $closedAt = now();
            // Cash-shift movements have an explicit shift foreign key. Use
            // that immutable operational record as their source of truth rather
            // than depending on created_at precision/timezone comparisons.
            $directCashMovements = DB::table('operations_cash_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('shift_id', $shiftId)
                ->orderBy('id')
                ->get(['direction', 'amount']);

            $directCashMovementTotal = '0.0000';
            foreach ($directCashMovements as $movement) {
                $directCashMovementTotal = $movement->direction === 'in'
                    ? Decimal::add($directCashMovementTotal, (string) $movement->amount)
                    : Decimal::subtractSigned($directCashMovementTotal, (string) $movement->amount);
            }

            // Other financial modules (receivables, payables, cheques and
            // advanced journals) do not write operations_cash_movements. Keep
            // their account-ledger legs in the time-bounded snapshot, while
            // excluding direct shift-movement journals to avoid double counting.
            $ledgerMovements = DB::table('ledger_lines as lines')
                ->join('ledger_entries as entries', function ($join): void {
                    $join->on('entries.id', '=', 'lines.ledger_entry_id')
                        ->on('entries.tenant_id', '=', 'lines.tenant_id')
                        ->on('entries.workspace_id', '=', 'lines.workspace_id');
                })
                ->where('lines.tenant_id', $tenant->getKey())
                ->where('lines.workspace_id', $workspace->getKey())
                ->where('lines.financial_account_id', $account->id)
                ->where('entries.currency', $baseCurrency)
                ->where('entries.created_at', '>=', $shift->opened_at)
                ->where('entries.created_at', '<=', $closedAt)
                ->when($shift->branch_id !== null, fn ($query) => $query->where('entries.branch_id', (int) $shift->branch_id))
                ->whereNotExists(function ($query) use ($tenant, $workspace, $shiftId): void {
                    $query->selectRaw('1')
                        ->from('operations_cash_movements as shift_movements')
                        ->where('shift_movements.tenant_id', $tenant->getKey())
                        ->where('shift_movements.workspace_id', $workspace->getKey())
                        ->where('shift_movements.shift_id', $shiftId)
                        ->whereColumn('shift_movements.ledger_entry_id', 'entries.id');
                })
                ->orderBy('lines.id')
                ->get(['lines.side', 'lines.amount']);

            $ledgerMovementTotal = '0.0000';
            foreach ($ledgerMovements as $movement) {
                $ledgerMovementTotal = $movement->side === 'debit'
                    ? Decimal::add($ledgerMovementTotal, (string) $movement->amount)
                    : Decimal::subtractSigned($ledgerMovementTotal, (string) $movement->amount);
            }

            $expectedAmount = Decimal::add(
                (string) $shift->opening_amount,
                Decimal::add($directCashMovementTotal, (string) ($ledgerMovementTotal ?? '0.0000')),
            );
            $differenceAmount = Decimal::subtractSigned($closingAmount, $expectedAmount);

            if (Decimal::compare($differenceAmount, '0') !== 0 && $reason === '') {
                throw ValidationException::withMessages([
                    'discrepancy_reason' => 'برای ثبت اختلاف موجودی پایان با مانده مورد انتظار دفترکل، شرح علت مغایرت الزامی است.',
                ]);
            }

            DB::table('operations_cash_shifts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $shiftId)
                ->update([
                    'status' => 'closed',
                    'closing_amount' => $closingAmount,
                    'closing_currency' => $baseCurrency,
                    'expected_closing_amount' => $expectedAmount,
                    'closing_difference_amount' => $differenceAmount,
                    'discrepancy_reason' => $reason !== '' ? $reason : null,
                    'closed_by' => $actor->id,
                    'closed_at' => $closedAt,
                    'updated_at' => $closedAt,
                ]);

            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.cash_shift.closed', 'operations_cash_shift', $shiftId, [
                'branch_id' => $shift->branch_id === null ? null : (int) $shift->branch_id,
                'financial_account_id' => (int) $account->id,
                'currency' => $baseCurrency,
                'opening_amount' => (string) $shift->opening_amount,
                'expected_closing_amount' => $expectedAmount,
                'closing_amount' => $closingAmount,
                'closing_difference_amount' => $differenceAmount,
                'discrepancy_reason' => $reason !== '' ? $reason : null,
            ]);
        });
    }

    /**
     * Resolve a scanned identifier inside the current tenant and workspace.
     * This endpoint intentionally returns an allow-listed product summary only.
     */
    public function resolveProductBarcode(int $workspaceId, User $actor, string $value, ?string $format = null): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $value = BarcodeValue::assertValid($value, $format);
        $prepared = BarcodeValue::prepareGs1ResolverValue($value, $format);
        $value = $prepared['resolver_value'] ?? '';
        if ($value === '') {
            return ['status' => 'unknown'];
        }

        $canonicalFormat = BarcodeValue::canonicalFormat($format);
        $gs1 = [];

        if (BarcodeValue::looksLikeGs1($value, $format)) {
            try {
                $gs1 = BarcodeValue::parseGs1($value);
            } catch (ValidationException) {
                // Some DataBar readers return the GTIN alone without AI
                // framing. Keep exact barcode resolution available and only
                // synthesize AI 01 for a structurally valid GTIN-14.
                if (preg_match('/^\d{14}$/', $value) === 1
                    && BarcodeValue::hasValidMod10CheckDigit($value)) {
                    $gs1 = ['01' => $value];
                }
            }
        }

        $lookupValues = [$value];
        $gtin = $gs1['01'] ?? $gs1['02'] ?? null;
        if (is_string($gtin) && preg_match('/^\d{14}$/', $gtin) === 1) {
            // A GTIN-14 with a zero packaging indicator can be stored in an
            // existing catalogue as EAN-13 or UPC-A. Keep all candidates as
            // strings and prefer the most specific, 14-digit representation.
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
            fn (string $candidate): bool => $candidate !== '',
        )));
        $hasSupplementalGs1Metadata = BarcodeValue::hasSupplementalGs1Metadata($gs1);

        $candidateHashes = array_map(
            fn (string $candidate): string => hash('sha256', $candidate),
            $lookupValues,
        );
        $candidateBarcodes = DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('value_hash', $candidateHashes)
            ->orderBy('id')
            ->get(['id', 'product_id', 'value', 'value_hash', 'format', 'status'])
            ->reject(fn (object $row): bool => $hasSupplementalGs1Metadata && (string) $row->value === $value
            )
            ->values();

        // Always inspect all equivalent identifiers, not only aliases when the
        // exact value is absent. Otherwise an exact inactive row can mask an
        // active GTIN-equivalent alias, and a direct match can hide a second
        // product that owns another representation of the same GTIN.
        // Compare exact strings in PHP because MySQL collations may otherwise
        // treat case variants as the same identifier.
        $legacyMatches = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNotNull('barcode')
            ->whereIn('barcode', $lookupValues)
            ->get(['id', 'tenant_id', 'workspace_id', 'sku', 'name', 'type', 'unit', 'barcode', 'status'])
            ->filter(fn (object $row): bool => in_array((string) $row->barcode, $lookupValues, true)
                && ! ($hasSupplementalGs1Metadata && (string) $row->barcode === $value)
            )
            ->values();

        $candidateProductIds = $candidateBarcodes->pluck('product_id')
            ->merge($legacyMatches->pluck('id'))
            ->unique();
        if ($candidateProductIds->count() > 1) {
            return ['status' => 'ambiguous'];
        }

        $barcode = $candidateBarcodes->first(
            fn (object $row): bool => $row->status === 'active' && (string) $row->value === $value,
        ) ?? $candidateBarcodes->firstWhere('status', 'active');

        $inactiveValues = $candidateBarcodes
            ->where('status', '!=', 'active')
            ->pluck('value')
            ->map(static fn ($candidate): string => (string) $candidate)
            ->all();
        $activeLegacyMatches = $legacyMatches
            ->reject(fn (object $row): bool => in_array((string) $row->barcode, $inactiveValues, true))
            ->values();

        $matchedBy = 'barcode';
        $product = null;

        if ($barcode) {
            $matchedBy = (string) $barcode->value === $value ? 'barcode' : 'gs1_gtin';
            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $barcode->product_id)
                ->first();
        } elseif ($activeLegacyMatches->isNotEmpty()) {
            $product = $activeLegacyMatches->first();
            if ((string) $product->barcode !== $value || count($lookupValues) > 1) {
                $matchedBy = 'gs1_gtin';
            }
        } elseif ($candidateBarcodes->isNotEmpty()) {
            // Preserve a precise inactive result when no active equivalent
            // identifier exists for this same product.
            $inactiveBarcode = $candidateBarcodes->firstWhere('value', $value)
                ?? $candidateBarcodes->first();
            if ($inactiveBarcode->status !== 'active') {
                return ['status' => 'inactive'];
            }
            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $inactiveBarcode->product_id)
                ->first();
            $matchedBy = (string) $inactiveBarcode->value === $value ? 'barcode' : 'gs1_gtin';
        } else {
            $product = $legacyMatches->first();
            if ($product && ((string) $product->barcode !== $value || count($lookupValues) > 1)) {
                $matchedBy = 'gs1_gtin';
            }
        }

        if (! $product) {
            return ['status' => 'unknown'];
        }

        if ($product->status !== 'active') {
            return ['status' => 'inactive'];
        }

        return [
            'status' => 'matched',
            'matched_by' => $matchedBy,
            'product' => [
                'id' => (int) $product->id,
                'name' => (string) $product->name,
                'sku' => (string) $product->sku,
                'type' => (string) $product->type,
                'unit' => (string) $product->unit,
                'barcode' => (string) ($product->barcode ?? ''),
                'scanned_value' => $value,
                'format' => $barcode?->format ?? $canonicalFormat,
                'gs1' => $gs1,
            ],
        ];
    }

    /**
     * List barcode identifiers assigned to a product in the active workspace.
     */
    public function productBarcodes(int $workspaceId, int $productId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $product = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productId)
            ->first(['id', 'barcode']);

        abort_unless($product, 404);

        $items = DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get(['id', 'value', 'format', 'is_primary', 'status', 'created_at'])
            ->map(function (object $row): array {
                $status = (string) $row->status;
                try {
                    BarcodeValue::assertProductIdentifier((string) $row->value, $row->format);
                } catch (ValidationException) {
                    // Older releases may have stored lot/serial GS1 values as
                    // product-wide aliases. Keep their history visible but inert.
                    $status = 'inactive';
                }

                return [
                    'id' => (int) $row->id,
                    'value' => (string) $row->value,
                    'format' => $row->format,
                    'is_primary' => (bool) $row->is_primary,
                    'status' => $status,
                    'created_at' => (string) $row->created_at,
                    'is_legacy' => false,
                ];
            })->all();

        $legacyValue = BarcodeValue::normalize((string) ($product->barcode ?? ''));
        $legacyStatus = 'active';
        if ($legacyValue !== '') {
            try {
                $legacyValue = BarcodeValue::assertProductIdentifier($legacyValue);
            } catch (ValidationException) {
                // Keep invalid legacy values visible for remediation, but never active.
                $legacyStatus = 'inactive';
            }

            $legacyHash = hash('sha256', $legacyValue);
            $registered = collect($items)->contains(
                fn (array $item): bool => hash_equals($legacyHash, hash('sha256', $item['value'])),
            );

            if (! $registered) {
                array_unshift($items, [
                    'id' => null,
                    'value' => $legacyValue,
                    'format' => null,
                    'is_primary' => true,
                    'status' => $legacyStatus,
                    'created_at' => null,
                    'is_legacy' => true,
                ]);
            }
        }

        return $items;
    }

    /**
     * Register an additional barcode. The old operations_products.barcode
     * column remains the primary compatibility field.
     */
    public function addProductBarcode(int $workspaceId, int $productId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $productId, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $value = BarcodeValue::assertProductIdentifier(
                (string) ($data['value'] ?? ''),
                $data['format'] ?? null,
                'value',
            );
            $format = BarcodeValue::canonicalFormat($data['format'] ?? null);
            $key = $data['idempotency_key'] ?? null;
            if (! is_string($key) || preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $key) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای ثبت بارکد معتبر نیست.',
                ]);
            }

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $productId)
                ->lockForUpdate()
                ->first();

            abort_unless($product, 404);

            $this->productBarcodeRegistry->ensureLegacyPrimaryBarcode(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $product,
                $actor,
                $key,
                (string) ($product->barcode ?? ''),
            );

            $legacyCollision = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereNotNull('barcode')
                ->where('barcode', $value)
                ->where('id', '!=', $productId)
                ->get(['id', 'barcode'])
                ->first(fn (object $row): bool => (string) $row->barcode === $value);

            if ($legacyCollision) {
                throw ValidationException::withMessages([
                    'value' => 'این شناسه از قبل در کاتالوگ همین فضای کاری استفاده شده است.',
                ]);
            }

            $valueHash = hash('sha256', $value);
            $makePrimary = (bool) ($data['is_primary'] ?? false) || trim((string) ($product->barcode ?? '')) === '';
            $payloadHash = hash('sha256', json_encode([
                'product_id' => $productId,
                'value_hash' => $valueHash,
                'format' => $format,
                'is_primary' => $makePrimary,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingEvent = DB::table('operations_product_barcode_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $key)
                ->first();

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)
                    || (int) $existingEvent->product_id !== $productId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای بارکد دیگری استفاده شده است.',
                    ]);
                }

                $metadata = json_decode((string) $existingEvent->metadata, true);

                return (int) ($metadata['barcode_id'] ?? 0);
            }

            $existingBarcode = DB::table('operations_product_barcodes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('value_hash', $valueHash)
                ->lockForUpdate()
                ->first();

            if ($existingBarcode) {
                if ((int) $existingBarcode->product_id !== $productId) {
                    throw ValidationException::withMessages([
                        'value' => 'این شناسه قبلاً به کالای دیگری در همین فضای کاری اختصاص یافته است.',
                    ]);
                }

                if ($existingBarcode->status !== 'active') {
                    throw ValidationException::withMessages([
                        'value' => 'این شناسه قبلاً غیرفعال شده است و قابل استفاده مجدد نیست.',
                    ]);
                }

                if ($makePrimary && ! (bool) $existingBarcode->is_primary) {
                    DB::table('operations_product_barcodes')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('product_id', $productId)
                        ->update(['is_primary' => false, 'updated_at' => now()]);

                    DB::table('operations_product_barcodes')
                        ->where('id', $existingBarcode->id)
                        ->update(['is_primary' => true, 'updated_at' => now()]);

                    DB::table('operations_products')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $productId)
                        ->update(['barcode' => $value, 'updated_at' => now()]);

                    DB::table('operations_product_barcode_events')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'product_id' => $productId,
                        'actor_user_id' => $actor->getKey(),
                        'event_type' => 'barcode_primary_changed',
                        'idempotency_key' => $key,
                        'payload_hash' => $payloadHash,
                        'metadata' => json_encode([
                            'barcode_id' => (int) $existingBarcode->id,
                            'value' => $value,
                            'format' => $format,
                            'is_primary' => true,
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'occurred_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'operations.product.barcode.primary_changed', 'operations_product', $productId, [
                        'barcode_id' => (int) $existingBarcode->id,
                        'value_hash' => $valueHash,
                    ]);
                }

                return (int) $existingBarcode->id;
            }

            $barcodeId = (int) DB::table('operations_product_barcodes')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $productId,
                'value' => $value,
                'value_hash' => $valueHash,
                'format' => $format,
                'is_primary' => $makePrimary,
                'status' => 'active',
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($makePrimary) {
                DB::table('operations_product_barcodes')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->where('id', '!=', $barcodeId)
                    ->update(['is_primary' => false, 'updated_at' => now()]);

                DB::table('operations_products')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $productId)
                    ->update(['barcode' => $value, 'updated_at' => now()]);
            }

            DB::table('operations_product_barcode_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $productId,
                'actor_user_id' => $actor->getKey(),
                'event_type' => $makePrimary ? 'barcode_primary_changed' : 'barcode_added',
                'idempotency_key' => $key,
                'payload_hash' => $payloadHash,
                'metadata' => json_encode([
                    'barcode_id' => $barcodeId,
                    'value' => $value,
                    'format' => $format,
                    'is_primary' => $makePrimary,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'operations.product.barcode.added', 'operations_product', $productId, [
                'barcode_id' => $barcodeId,
                'value_hash' => $valueHash,
                'is_primary' => $makePrimary,
            ]);

            return $barcodeId;
        });
    }

    /**
     * Disable a barcode without deleting its immutable history or allowing
     * the identifier to be silently reassigned to another product.
     */
    public function removeProductBarcode(int $workspaceId, int $productId, int $barcodeId, User $actor, string $idempotencyKey): void
    {
        DB::transaction(function () use ($workspaceId, $productId, $barcodeId, $actor, $idempotencyKey): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای حذف بارکد معتبر نیست.',
                ]);
            }

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $productId)
                ->lockForUpdate()
                ->first();

            abort_unless($product, 404);

            $barcode = DB::table('operations_product_barcodes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $productId)
                ->where('id', $barcodeId)
                ->lockForUpdate()
                ->first();

            abort_unless($barcode, 404);

            $payloadHash = hash('sha256', json_encode([
                'product_id' => $productId,
                'barcode_id' => $barcodeId,
                'action' => 'remove',
            ], JSON_THROW_ON_ERROR));

            $existingEvent = DB::table('operations_product_barcode_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)
                    || (int) $existingEvent->product_id !== $productId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای عملیات دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            if ($barcode->status === 'inactive') {
                return;
            }

            $wasPrimary = (bool) $barcode->is_primary || (string) ($product->barcode ?? '') === (string) $barcode->value;
            $nextPrimary = null;

            if ($wasPrimary) {
                $nextPrimary = DB::table('operations_product_barcodes')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('product_id', $productId)
                    ->where('status', 'active')
                    ->where('id', '!=', $barcodeId)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();
            }

            DB::table('operations_product_barcodes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $barcodeId)
                ->update([
                    'status' => 'inactive',
                    'is_primary' => false,
                    'updated_at' => now(),
                ]);

            if ($wasPrimary) {
                if ($nextPrimary) {
                    DB::table('operations_product_barcodes')
                        ->where('id', $nextPrimary->id)
                        ->update(['is_primary' => true, 'updated_at' => now()]);
                }

                DB::table('operations_products')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $productId)
                    ->update([
                        'barcode' => $nextPrimary?->value,
                        'updated_at' => now(),
                    ]);
            }

            DB::table('operations_product_barcode_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $productId,
                'actor_user_id' => $actor->getKey(),
                'event_type' => 'barcode_removed',
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'metadata' => json_encode([
                    'barcode_id' => $barcodeId,
                    'value_hash' => (string) $barcode->value_hash,
                    'was_primary' => $wasPrimary,
                    'promoted_barcode_id' => $nextPrimary?->id,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'operations.product.barcode.removed', 'operations_product', $productId, [
                'barcode_id' => $barcodeId,
                'value_hash' => (string) $barcode->value_hash,
                'was_primary' => $wasPrimary,
            ]);
        });
    }

    /**
     * Reconcile the legacy primary barcode before adding aliases. This keeps
     * product forms that still write operations_products.barcode compatible.
     */

}
