<?php

namespace App\Services\Operations;

use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Manufacturing\ManufacturingCostingLedgerService;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Workspaces\AutomaticBusinessResourceCodeGenerator;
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
        private readonly InventoryTraceabilityService $inventoryTraceability,
        private readonly AutomaticBusinessResourceCodeGenerator $resourceCodes,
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
        $actorQuery = DB::table('users')->where('id', $actor->getKey());

        if (DB::transactionLevel() > 0) {
            $actorQuery->lockForUpdate();
        }

        $actorRecord = $actorQuery->first(['disabled_at']);

        if (! $actorRecord || $actorRecord->disabled_at !== null) {
            throw new AuthorizationException('An active account is required to access Operations.');
        }

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);
        $this->profileAccess->assertSupportsAnyModule($workspace, $requiredProfileModules);
        $tenantMembership = DB::table('tenant_user')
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

    private function assertFinanceWritePermission(int $workspaceId, User $actor): void
    {
        $tenant = $this->currentTenant->require();
        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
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

        $parties = $partiesQuery->paginate(20)->withQueryString();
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
        $inventoryReorderPoliciesQuery = DB::table('operations_inventory_reorder_policies as policies')
            ->where('policies.tenant_id', $tenant->getKey())
            ->where('policies.workspace_id', $workspace->getKey())
            ->join('operations_warehouses as reorder_warehouses', function ($join): void {
                $join->on('reorder_warehouses.id', '=', 'policies.warehouse_id')
                    ->on('reorder_warehouses.tenant_id', '=', 'policies.tenant_id')
                    ->on('reorder_warehouses.workspace_id', '=', 'policies.workspace_id');
            })
            ->join('operations_products as reorder_products', function ($join): void {
                $join->on('reorder_products.id', '=', 'policies.product_id')
                    ->on('reorder_products.tenant_id', '=', 'policies.tenant_id')
                    ->on('reorder_products.workspace_id', '=', 'policies.workspace_id');
            })
            ->leftJoin('operations_stock_balances as reorder_balances', function ($join): void {
                $join->on('reorder_balances.warehouse_id', '=', 'policies.warehouse_id')
                    ->on('reorder_balances.product_id', '=', 'policies.product_id')
                    ->on('reorder_balances.tenant_id', '=', 'policies.tenant_id')
                    ->on('reorder_balances.workspace_id', '=', 'policies.workspace_id');
            })
            ->leftJoin('operations_units as reorder_units', function ($join): void {
                $join->on('reorder_units.id', '=', 'reorder_products.unit_id')
                    ->on('reorder_units.tenant_id', '=', 'reorder_products.tenant_id')
                    ->on('reorder_units.workspace_id', '=', 'reorder_products.workspace_id');
            })
            ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('policies.warehouse_id', $visibleWarehouseIds))
            ->select(
                'policies.id', 'policies.warehouse_id', 'policies.product_id',
                'policies.minimum_quantity', 'policies.target_quantity', 'policies.status', 'policies.revision',
                'reorder_warehouses.branch_id as branch_id', 'reorder_warehouses.name as warehouse_name',
                'reorder_products.name as product_name', 'reorder_products.sku',
                'reorder_units.name as unit_name', 'reorder_units.symbol as unit_symbol',
            )
            ->selectRaw('COALESCE(reorder_balances.quantity, 0) as on_hand_quantity')
            ->selectRaw('COALESCE(reorder_balances.reserved_quantity, 0) as reserved_quantity');
        $inventoryReorderPolicies = $inventoryReorderPoliciesQuery
            ->orderBy('reorder_warehouses.name')->orderBy('reorder_products.name')
            ->paginate(20)->withQueryString()
            ->through(static function ($policy): array {
                $onHand = Decimal::add((string) $policy->on_hand_quantity, '0');
                $reserved = Decimal::add((string) $policy->reserved_quantity, '0');
                $availableRaw = Decimal::subtract($onHand, $reserved);
                $available = Decimal::compare($availableRaw, '0') < 0 ? '0.0000' : $availableRaw;
                $minimum = Decimal::add((string) $policy->minimum_quantity, '0');
                $target = Decimal::add((string) $policy->target_quantity, '0');
                $reorderRequired = $policy->status === 'active' && Decimal::compare($available, $minimum) < 0;
                $suggested = $reorderRequired && Decimal::compare($target, $available) > 0
                    ? Decimal::subtract($target, $available)
                    : '0.0000';

                return [
                    'id' => (int) $policy->id,
                    'warehouse_id' => (int) $policy->warehouse_id,
                    'branch_id' => $policy->branch_id === null ? null : (int) $policy->branch_id,
                    'warehouse_name' => (string) $policy->warehouse_name,
                    'product_id' => (int) $policy->product_id,
                    'product_name' => (string) $policy->product_name,
                    'sku' => (string) $policy->sku,
                    'unit_name' => (string) ($policy->unit_name ?? ''),
                    'unit_symbol' => (string) ($policy->unit_symbol ?? ''),
                    'on_hand_quantity' => $onHand,
                    'reserved_quantity' => $reserved,
                    'available_quantity' => $available,
                    'minimum_quantity' => $minimum,
                    'target_quantity' => $target,
                    'suggested_replenishment' => $suggested,
                    'reorder_required' => $reorderRequired,
                    'status' => (string) $policy->status,
                    'revision' => (int) $policy->revision,
                ];
            });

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

        $traceabilityUnits = collect();
        $traceabilityEvents = collect();

        if ($section === 'inventory') {
            $traceabilityUnitsQuery = DB::table('operations_inventory_traceability_units as trace_units')
                ->where('trace_units.tenant_id', $tenant->getKey())
                ->where('trace_units.workspace_id', $workspace->getKey())
                ->where('trace_units.remaining_quantity', '>', 0)
                ->join('operations_products as trace_products', function ($join): void {
                    $join->on('trace_products.id', '=', 'trace_units.product_id')
                        ->on('trace_products.tenant_id', '=', 'trace_units.tenant_id')
                        ->on('trace_products.workspace_id', '=', 'trace_units.workspace_id');
                })
                ->join('operations_warehouses as trace_warehouses', function ($join): void {
                    $join->on('trace_warehouses.id', '=', 'trace_units.warehouse_id')
                        ->on('trace_warehouses.tenant_id', '=', 'trace_units.tenant_id')
                        ->on('trace_warehouses.workspace_id', '=', 'trace_units.workspace_id');
                })
                ->leftJoin('operations_units as trace_stock_units', function ($join): void {
                    $join->on('trace_stock_units.id', '=', 'trace_products.unit_id')
                        ->on('trace_stock_units.tenant_id', '=', 'trace_units.tenant_id')
                        ->on('trace_stock_units.workspace_id', '=', 'trace_units.workspace_id');
                })
                ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search): void {
                    $nested->where('trace_products.name', 'like', "%{$search}%")
                        ->orWhere('trace_products.sku', 'like', "%{$search}%")
                        ->orWhere('trace_units.lot_number', 'like', "%{$search}%")
                        ->orWhere('trace_units.serial_number', 'like', "%{$search}%");
                }));

            if ($allowedBranchIds !== null) {
                $traceabilityUnitsQuery->whereIn('trace_units.warehouse_id', $visibleWarehouseIds);
            }

            $reservedTraceabilityByUnit = DB::table('operations_stock_reservation_traceability_allocations as reserved_allocations')
                ->join('operations_stock_reservations as active_reservations', function ($join): void {
                    $join->on('active_reservations.id', '=', 'reserved_allocations.reservation_id')
                        ->on('active_reservations.tenant_id', '=', 'reserved_allocations.tenant_id')
                        ->on('active_reservations.workspace_id', '=', 'reserved_allocations.workspace_id');
                })
                ->where('reserved_allocations.tenant_id', $tenant->getKey())
                ->where('reserved_allocations.workspace_id', $workspace->getKey())
                ->where('active_reservations.status', 'reserved')
                ->select('reserved_allocations.traceability_unit_id')
                ->selectRaw('SUM(reserved_allocations.quantity) AS reserved_quantity')
                ->groupBy('reserved_allocations.traceability_unit_id');

            $traceabilityUnits = $traceabilityUnitsQuery
                ->leftJoinSub(
                    $reservedTraceabilityByUnit,
                    'reserved_traceability',
                    'reserved_traceability.traceability_unit_id',
                    '=',
                    'trace_units.id',
                )
                ->select([
                    'trace_units.id',
                    'trace_units.product_id',
                    'trace_units.warehouse_id',
                    'trace_units.tracking_mode',
                    'trace_units.lot_number',
                    'trace_units.serial_number',
                    'trace_units.expires_on',
                    'trace_units.remaining_quantity',
                    'trace_units.received_at',
                    'trace_products.name as product_name',
                    'trace_products.sku',
                    'trace_warehouses.name as warehouse_name',
                    'trace_stock_units.name as unit_name',
                    'trace_stock_units.symbol as unit_symbol',
                ])
                ->selectRaw('COALESCE(reserved_traceability.reserved_quantity, 0) AS reserved_quantity')
                ->selectRaw(
                    "CASE WHEN trace_units.expires_on IS NULL THEN 'no_expiry' WHEN trace_units.expires_on < ? THEN 'expired' WHEN trace_units.expires_on <= ? THEN 'expiring' ELSE 'valid' END AS expiry_status",
                    [now()->toDateString(), now()->addDays(30)->toDateString()],
                )
                ->orderBy('trace_products.name')
                ->orderByRaw('CASE WHEN trace_units.expires_on IS NULL THEN 1 ELSE 0 END')
                ->orderBy('trace_units.expires_on')
                ->orderBy('trace_units.id')
                ->paginate(20)
                ->withQueryString();

            $traceabilityUnits->getCollection()->transform(static function (object $unit): object {
                $unit->available_quantity = Decimal::subtract(
                    (string) $unit->remaining_quantity,
                    (string) $unit->reserved_quantity,
                );

                return $unit;
            });

            $traceabilityEventsQuery = DB::table('operations_inventory_traceability_events as trace_events')
                ->where('trace_events.tenant_id', $tenant->getKey())
                ->where('trace_events.workspace_id', $workspace->getKey())
                ->join('operations_inventory_traceability_units as event_units', function ($join): void {
                    $join->on('event_units.id', '=', 'trace_events.traceability_unit_id')
                        ->on('event_units.tenant_id', '=', 'trace_events.tenant_id')
                        ->on('event_units.workspace_id', '=', 'trace_events.workspace_id');
                })
                ->join('operations_products as event_products', function ($join): void {
                    $join->on('event_products.id', '=', 'event_units.product_id')
                        ->on('event_products.tenant_id', '=', 'event_units.tenant_id')
                        ->on('event_products.workspace_id', '=', 'event_units.workspace_id');
                })
                ->leftJoin('operations_warehouses as from_warehouses', function ($join): void {
                    $join->on('from_warehouses.id', '=', 'trace_events.from_warehouse_id')
                        ->on('from_warehouses.tenant_id', '=', 'trace_events.tenant_id')
                        ->on('from_warehouses.workspace_id', '=', 'trace_events.workspace_id');
                })
                ->leftJoin('operations_warehouses as to_warehouses', function ($join): void {
                    $join->on('to_warehouses.id', '=', 'trace_events.to_warehouse_id')
                        ->on('to_warehouses.tenant_id', '=', 'trace_events.tenant_id')
                        ->on('to_warehouses.workspace_id', '=', 'trace_events.workspace_id');
                })
                ->leftJoin('users as trace_actors', 'trace_actors.id', '=', 'trace_events.created_by')
                ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search): void {
                    $nested->where('event_products.name', 'like', "%{$search}%")
                        ->orWhere('event_products.sku', 'like', "%{$search}%")
                        ->orWhere('event_units.lot_number', 'like', "%{$search}%")
                        ->orWhere('event_units.serial_number', 'like', "%{$search}%");
                }));

            if ($allowedBranchIds !== null) {
                $traceabilityEventsQuery->where(function ($query) use ($visibleWarehouseIds): void {
                    $query->whereIn('trace_events.from_warehouse_id', $visibleWarehouseIds)
                        ->orWhereIn('trace_events.to_warehouse_id', $visibleWarehouseIds);
                });
            }

            $traceabilityEvents = $traceabilityEventsQuery
                ->select([
                    'trace_events.id',
                    'trace_events.event_type',
                    'trace_events.quantity',
                    'trace_events.occurred_at',
                    'event_units.tracking_mode',
                    'event_units.lot_number',
                    'event_units.serial_number',
                    'event_units.expires_on',
                    'event_products.name as product_name',
                    'event_products.sku',
                    ...($allowedBranchIds === null
                        ? [
                            'from_warehouses.name as from_warehouse_name',
                            'to_warehouses.name as to_warehouse_name',
                        ]
                        : []),
                    'trace_actors.name as actor_name',
                ])
                ->orderByDesc('trace_events.id')
                ->paginate(20)
                ->withQueryString();
        }

        $manualReservations = collect();
        if ($section === 'inventory') {
            $manualReservationsQuery = DB::table('operations_stock_reservations as reservations')
                ->where('reservations.tenant_id', $tenant->getKey())
                ->where('reservations.workspace_id', $workspace->getKey())
                ->whereNull('reservations.sale_order_id')
                ->join('operations_products as reservation_products', function ($join): void {
                    $join->on('reservation_products.id', '=', 'reservations.product_id')
                        ->on('reservation_products.tenant_id', '=', 'reservations.tenant_id')
                        ->on('reservation_products.workspace_id', '=', 'reservations.workspace_id');
                })
                ->join('operations_warehouses as reservation_warehouses', function ($join): void {
                    $join->on('reservation_warehouses.id', '=', 'reservations.warehouse_id')
                        ->on('reservation_warehouses.tenant_id', '=', 'reservations.tenant_id')
                        ->on('reservation_warehouses.workspace_id', '=', 'reservations.workspace_id');
                })
                ->leftJoin('users as reservation_actors', 'reservation_actors.id', '=', 'reservations.created_by')
                ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search): void {
                    $nested->where('reservation_products.name', 'like', "%{$search}%")
                        ->orWhere('reservation_products.sku', 'like', "%{$search}%")
                        ->orWhere('reservations.reference', 'like', "%{$search}%");
                }));

            if ($allowedBranchIds !== null) {
                $manualReservationsQuery->whereIn('reservations.warehouse_id', $visibleWarehouseIds);
            }

            $manualReservations = $manualReservationsQuery
                ->select([
                    'reservations.id',
                    'reservations.warehouse_id',
                    'reservations.product_id',
                    'reservations.quantity',
                    'reservations.status',
                    'reservations.reference',
                    'reservations.reason',
                    'reservations.created_at',
                    'reservations.released_at',
                    'reservations.consumed_at',
                    'reservation_products.name as product_name',
                    'reservation_products.sku',
                    'reservation_warehouses.name as warehouse_name',
                    'reservation_warehouses.branch_id',
                    'reservation_actors.name as actor_name',
                ])
                ->orderByDesc('reservations.id')
                ->paginate(20)
                ->withQueryString();

            $reservationIds = collect($manualReservations->items())
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $traceabilityLabels = [];
            if ($reservationIds !== []) {
                $allocations = DB::table('operations_stock_reservation_traceability_allocations as allocations')
                    ->join('operations_inventory_traceability_units as trace_units', function ($join): void {
                        $join->on('trace_units.id', '=', 'allocations.traceability_unit_id')
                            ->on('trace_units.tenant_id', '=', 'allocations.tenant_id')
                            ->on('trace_units.workspace_id', '=', 'allocations.workspace_id');
                    })
                    ->where('allocations.tenant_id', $tenant->getKey())
                    ->where('allocations.workspace_id', $workspace->getKey())
                    ->whereIn('allocations.reservation_id', $reservationIds)
                    ->orderBy('allocations.reservation_id')
                    ->orderBy('allocations.id')
                    ->get([
                        'allocations.reservation_id',
                        'allocations.quantity',
                        'trace_units.lot_number',
                        'trace_units.serial_number',
                        'trace_units.expires_on',
                    ]);

                foreach ($allocations as $allocation) {
                    $reservationId = (int) $allocation->reservation_id;
                    if ($allocation->serial_number !== null) {
                        $label = 'سریال '.$allocation->serial_number;
                    } else {
                        $label = 'بچ '.(string) ($allocation->lot_number ?? '—')
                            .' · مقدار '.(string) $allocation->quantity;
                        if ($allocation->expires_on !== null) {
                            $label .= ' · انقضا '.$allocation->expires_on;
                        }
                    }
                    $traceabilityLabels[$reservationId][] = $label;
                }
            }

            foreach ($manualReservations->getCollection() as $reservation) {
                $labels = $traceabilityLabels[(int) $reservation->id] ?? [];
                $reservation->traceability_summary = $labels === []
                    ? 'بدون رهگیری'
                    : implode('، ', $labels);
            }
        }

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
                ...($canViewFinancials ? ['operations_sales_orders.total_amount'] : []),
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
                $orderItemsTable.'.entered_unit_price',
                'entered_units.name as entered_unit_name',
                'entered_units.symbol as entered_unit_symbol',
                $orderItemsTable.'.returned_quantity',
                ...($canViewFinancials ? [$orderItemsTable.'.unit_price'] : []),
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
                'balances' => $balances, 'movements' => $movements, 'orders' => $orders, 'orderItems' => $orderItems, 'shifts' => $shifts,
                'transfers' => $transfers, 'stocktakes' => $stocktakes, 'stocktakeItems' => $stocktakeItems,
                'traceabilityUnits' => $traceabilityUnits, 'traceabilityEvents' => $traceabilityEvents,
                'manualReservations' => $manualReservations,
                'inventoryReorderPolicies' => $inventoryReorderPolicies,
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
                'accounts' => $canViewFinancials
                    ? $scope(DB::table('financial_accounts'))
                        ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('branch_id', $allowedBranchIds))
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->get(['id', 'name', 'currency', 'branch_id'])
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
            $barcode = trim((string) ($data['barcode'] ?? ''));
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
            $barcode = filled($data['barcode'] ?? null) ? trim((string) $data['barcode']) : null;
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
                || DB::table('operations_stocktake_session_items')->where('tenant_id', $tenant->id)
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

    public function saveInventoryReorderPolicy(
        int $workspaceId, User $actor, array $data, ?int $policyId = null,
    ): int {
        return DB::transaction(function () use ($workspaceId, $actor, $data, $policyId): int {
            $tenant = $this->currentTenant->require();
            $candidatePolicy = null;
            if ($policyId !== null) {
                $candidatePolicy = DB::table('operations_inventory_reorder_policies')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspaceId)
                    ->where('id', $policyId)->first();
                abort_unless($candidatePolicy, 404);
            }
            $warehouseId = $policyId === null ? (int) ($data['warehouse_id'] ?? 0) : (int) $candidatePolicy->warehouse_id;
            $productId = $policyId === null ? (int) ($data['product_id'] ?? 0) : (int) $candidatePolicy->product_id;
            $candidateWarehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspaceId)
                ->where('id', $warehouseId)->first();
            abort_unless($candidateWarehouse, 404);
            $branchIds = $candidateWarehouse->branch_id === null ? [] : [(int) $candidateWarehouse->branch_id];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $warehouseId)->lockForUpdate()->first();
            if (! $warehouse || $warehouse->status !== 'active') {
                throw ValidationException::withMessages(['warehouse_id' => 'برای سیاست سفارش مجدد باید یک انبار فعال انتخاب شود.']);
            }
            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('id', $productId)->lockForUpdate()->first(['id', 'type', 'track_inventory', 'status']);
            if (! $product || $product->status !== 'active' || $product->type !== 'product' || ! $product->track_inventory) {
                throw ValidationException::withMessages(['product_id' => 'فقط کالای فعالِ دارای رهگیری موجودی می‌تواند سیاست سفارش مجدد داشته باشد.']);
            }
            $minimum = Decimal::add((string) ($data['minimum_quantity'] ?? ''), '0');
            $target = Decimal::add((string) ($data['target_quantity'] ?? ''), '0');
            $status = (string) ($data['status'] ?? 'active');
            if (Decimal::compare($minimum, '0') < 0 || Decimal::compare($target, $minimum) <= 0 || ! in_array($status, ['active', 'inactive'], true)) {
                throw ValidationException::withMessages(['minimum_quantity' => 'حداقل موجودی باید نامنفی و سطح هدف باید از آن بیشتر باشد.']);
            }
            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای سیاست موجودی معتبر نیست.']);
            }
            $expectedRevision = $policyId === null ? null : (int) ($data['expected_revision'] ?? 0);
            if ($policyId !== null && $expectedRevision < 1) {
                throw ValidationException::withMessages(['expected_revision' => 'نسخه فعلی سیاست برای ویرایش الزامی است.']);
            }
            $payload = [
                'operation' => $policyId === null ? 'create' : 'update',
                'policy_id' => $policyId, 'warehouse_id' => $warehouseId, 'product_id' => $productId,
                'minimum_quantity' => $minimum, 'target_quantity' => $target, 'status' => $status,
                'expected_revision' => $expectedRevision,
            ];
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $existingEvent = DB::table('operations_inventory_reorder_policy_events')
                ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existingEvent !== null) {
                $samePolicy = $policyId === null || (int) $existingEvent->policy_id === $policyId;
                if ($samePolicy && hash_equals((string) $existingEvent->payload_hash, $payloadHash)) {
                    return (int) $existingEvent->policy_id;
                }
                throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای سیاست یا تغییر دیگری استفاده شده است.']);
            }
            $now = now();
            if ($policyId === null) {
                $duplicate = DB::table('operations_inventory_reorder_policies')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('warehouse_id', $warehouseId)->where('product_id', $productId)->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages(['product_id' => 'برای این کالا و انبار قبلاً سیاست سفارش مجدد ثبت شده است.']);
                }
                $savedPolicyId = (int) DB::table('operations_inventory_reorder_policies')->insertGetId([
                    'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                    'warehouse_id' => $warehouseId, 'product_id' => $productId,
                    'minimum_quantity' => $minimum, 'target_quantity' => $target, 'status' => $status,
                    'revision' => 1, 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $revision = 1;
                $eventType = 'created';
            } else {
                $policy = DB::table('operations_inventory_reorder_policies')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('id', $policyId)->lockForUpdate()->first();
                abort_unless($policy, 404);
                if ((int) $policy->warehouse_id !== $warehouseId || (int) $policy->product_id !== $productId) {
                    throw new AuthorizationException('هویت کالا و انبار سیاست پس از ایجاد قابل تغییر نیست.');
                }
                if ((int) $policy->revision !== $expectedRevision) {
                    throw ValidationException::withMessages(['expected_revision' => 'این سیاست توسط درخواست دیگری تغییر کرده است؛ صفحه را تازه‌سازی کنید.']);
                }
                $revision = $expectedRevision + 1;
                DB::table('operations_inventory_reorder_policies')
                    ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                    ->where('id', $policyId)->update([
                        'minimum_quantity' => $minimum, 'target_quantity' => $target, 'status' => $status,
                        'revision' => $revision, 'updated_by' => $actor->getKey(), 'updated_at' => $now,
                    ]);
                $savedPolicyId = $policyId;
                $eventType = 'updated';
            }
            $eventPayload = [...$payload, 'policy_id' => $savedPolicyId, 'revision' => $revision];
            DB::table('operations_inventory_reorder_policy_events')->insert([
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'policy_id' => $savedPolicyId, 'revision' => $revision, 'event_type' => $eventType,
                'payload' => json_encode($eventPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'payload_hash' => $payloadHash, 'idempotency_key' => $idempotencyKey,
                'actor_id' => $actor->getKey(), 'created_at' => $now,
            ]);
            $this->audit(
                (int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(),
                'operations.inventory.reorder_policy.'.$eventType, 'operations_inventory_reorder_policy', $savedPolicyId,
                [
                    'branch_id' => $warehouse->branch_id === null ? null : (int) $warehouse->branch_id,
                    'warehouse_id' => $warehouseId, 'product_id' => $productId,
                    'revision' => $revision, 'status' => $status,
                ],
            );
            return $savedPolicyId;
        }, 3);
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

    public function consumeManufacturingStock(int $workspaceId, User $actor, int $productId, int $warehouseId, string $quantity, string $idempotencyKey, int $productionOrderId, string $reason, ?int $sourceItemId = null): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $productId, $warehouseId, $quantity, $idempotencyKey, $productionOrderId, $reason, $sourceItemId): int {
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
            $movementId = $this->applyStock(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $productId, $warehouseId,
                '-'.$quantity, $idempotencyKey, (int) $actor->getKey(),
                'manufacturing_consumption', 'manufacturing_order', $productionOrderId, $reason,
            );
            $this->inventoryTraceability->consume(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $productId, $warehouseId,
                $movementId, $quantity, $actor, 'manufacturing_consumption',
                'manufacturing_order', $productionOrderId, $sourceItemId,
            );

            return $movementId;
        });
    }

    public function receiveManufacturingStock(int $workspaceId, User $actor, int $productId, int $warehouseId, string $quantity, string $unitCost, string $currency, string $idempotencyKey, int $productionOrderId, string $reason, array $traceability = []): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $productId, $warehouseId, $quantity, $unitCost, $currency, $idempotencyKey, $productionOrderId, $reason, $traceability): int {
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [$warehouseId]);
            if ($branchIds === null) {
                throw ValidationException::withMessages(['warehouse_id' => 'محدوده انبار معتبر نیست.']);
            }
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds, false, true);
            $movementId = $this->applyStock(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $productId, $warehouseId,
                $quantity, $idempotencyKey, (int) $actor->getKey(), 'manufacturing_output',
                'manufacturing_order', $productionOrderId, $reason, $unitCost, $currency,
            );
            $this->inventoryTraceability->registerInbound(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $productId, $warehouseId,
                $movementId, $quantity, $actor, 'manufacturing_output', $productionOrderId, null, $traceability,
            );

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
            $this->inventoryTraceability->consume(
                (int) $tenant->getKey(), (int) $workspace->getKey(),
                (int) $output->product_id, (int) $output->warehouse_id,
                $reversalMovementId, $quantity, $actor,
                'manufacturing_output_reversal', 'manufacturing_output_reversal',
                $outputId, null,
                [
                    'origin_movement_id' => (int) $movement->id,
                    'movement_reference_type' => 'manufacturing_output_reversal',
                    'movement_reference_id' => $outputId,
                ],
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
            $this->inventoryTraceability->restoreMovementConsumption(
                (int) $tenant->getKey(), (int) $workspace->getKey(),
                (int) $issue->product_id, (int) $issue->warehouse_id,
                (int) $issue->inventory_movement_id, $reversalMovementId, $quantity, $actor,
                'manufacturing_consumption', 'manufacturing_consumption_reversal_in',
                'manufacturing_material_issue_reversal', $issueId, null,
                'manufacturing_material_issue_reversal', $issueId,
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
                    $movementId = $this->applyStock(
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
                    );
                    $this->inventoryTraceability->consume(
                        (int) $tenant->getKey(), (int) $workspace->getKey(),
                        (int) $reservation->product_id, (int) $reservation->warehouse_id,
                        $movementId, $quantity, $actor, 'restaurant_consumption',
                        'restaurant_ingredient_reservation', $orderId, (int) $reservation->id,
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

    private function applyStock(int $tenantId, int $workspaceId, int $productId, int $warehouseId, string $delta, string $key, int $actorId, string $type, ?string $referenceType = null, ?int $referenceId = null, ?string $reason = null, ?string $unitCost = null, ?string $currency = null, ?string $enteredQuantity = null, ?int $enteredUnitId = null, ?string $conversionFactor = null): int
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
        $movementId = (int) DB::table('operations_inventory_movements')->insertGetId([
            'tenant_id' => $tenantId, 'workspace_id' => $workspaceId, 'warehouse_id' => $warehouseId, 'product_id' => $productId,
            'type' => $type, 'reason' => $reason, 'quantity' => $delta, 'reference_type' => $referenceType, 'reference_id' => $referenceId,
            'entered_quantity' => $enteredQuantity,
            'entered_unit_id' => $enteredUnitId,
            'unit_conversion_factor' => $conversionFactor,
            'unit_cost' => $movementUnitCost, 'total_cost' => $movementTotalCost, 'valuation_currency' => $movementCurrency,
            'idempotency_key' => $key, 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $movementId;
    }


    public function reserveManualInventory(int $workspaceId, User $actor, array $data): array
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): array {
            $requestKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $requestKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'کلید ثبت رزرو معتبر نیست.',
                ]);
            }

            $warehouseId = (int) ($data['warehouse_id'] ?? 0);
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [$warehouseId]);
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds ?? []);
            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $warehouseId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'انبار فعال و مجاز برای رزرو پیدا نشد.',
                ]);
            }

            $referenceInput = $data['reference'] ?? '';
            $reasonInput = $data['reason'] ?? null;
            if (! is_string($referenceInput) || ! is_string($reasonInput)) {
                throw ValidationException::withMessages([
                    'reason' => 'مرجع و علت رزرو باید متن معتبر باشند.',
                ]);
            }

            $reference = trim($referenceInput);
            $reason = trim($reasonInput);
            if (mb_strlen($reference) > 100 || mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
                throw ValidationException::withMessages([
                    'reason' => 'علت رزرو باید بین ۳ تا ۲۵۵ نویسه باشد و مرجع حداکثر ۱۰۰ نویسه است.',
                ]);
            }

            $items = $data['items'] ?? null;
            if (! is_array($items) || $items === [] || count($items) > 100) {
                throw ValidationException::withMessages([
                    'items' => 'برای رزرو مستقل، بین ۱ تا ۱۰۰ قلم معتبر لازم است.',
                ]);
            }

            $itemsByProduct = [];
            foreach ($items as $item) {
                if (! is_array($item)) {
                    throw ValidationException::withMessages([
                        'items' => 'ساختار قلم رزرو معتبر نیست.',
                    ]);
                }

                $productId = (int) ($item['product_id'] ?? 0);
                $quantityInput = $item['quantity'] ?? null;
                $rawQuantity = is_string($quantityInput) || is_numeric($quantityInput)
                    ? trim((string) $quantityInput)
                    : '';
                $lotInput = $item['lot_number'] ?? null;
                $serialInput = $item['serial_numbers'] ?? [];

                if ($productId < 1
                    || preg_match('/^\d+(?:\.\d{1,4})?$/D', $rawQuantity) !== 1
                    || isset($itemsByProduct[$productId])
                    || ($lotInput !== null && ! is_string($lotInput))
                    || ! is_array($serialInput)) {
                    throw ValidationException::withMessages([
                        'items' => 'کالاها، مقدارها و شناسه‌های رهگیری رزرو باید معتبر و بدون تکرار باشند.',
                    ]);
                }

                try {
                    $quantity = Decimal::add($rawQuantity, '0');
                } catch (\InvalidArgumentException) {
                    throw ValidationException::withMessages([
                        'items' => 'مقدار رزرو باید عددی مثبت با حداکثر چهار رقم اعشار باشد.',
                    ]);
                }

                if (Decimal::compare($quantity, '0') <= 0) {
                    throw ValidationException::withMessages([
                        'items' => 'مقدار هر رزرو باید بیشتر از صفر باشد.',
                    ]);
                }

                $lotNumber = trim((string) ($lotInput ?? ''));
                $serialNumbers = [];
                foreach ($serialInput as $serial) {
                    if (! is_string($serial)) {
                        throw ValidationException::withMessages([
                            'serial_numbers' => 'هر شماره‌سریال باید متن معتبر باشد.',
                        ]);
                    }

                    $serial = trim($serial);
                    if ($serial !== '') {
                        $serialNumbers[] = $serial;
                    }
                }

                if (mb_strlen($lotNumber) > 100
                    || count($serialNumbers) > 500
                    || count(array_unique($serialNumbers)) !== count($serialNumbers)
                    || collect($serialNumbers)->contains(static fn (string $serial): bool => mb_strlen($serial) > 100)) {
                    throw ValidationException::withMessages([
                        'items' => 'شماره بچ یا فهرست شماره‌سریال‌های رزرو معتبر نیست.',
                    ]);
                }

                $itemsByProduct[$productId] = [
                    'quantity' => $quantity,
                    'lot_number' => $lotNumber,
                    'serial_numbers' => $serialNumbers,
                ];
            }
            ksort($itemsByProduct);

            $quantities = array_map(
                static fn (array $item): string => $item['quantity'],
                $itemsByProduct,
            );
            $traceabilitySelections = [];
            foreach ($itemsByProduct as $productId => $item) {
                if ($item['lot_number'] !== '' || $item['serial_numbers'] !== []) {
                    $traceabilitySelections[(int) $productId] = [
                        'lot_number' => $item['lot_number'] !== '' ? $item['lot_number'] : null,
                        'serial_numbers' => $item['serial_numbers'],
                    ];
                }
            }

            // Preserve the previous hash for non-tracked reservations so an in-flight
            // idempotency replay remains valid across this additive schema extension.
            $payload = [
                'actor_id' => $actor->getKey(),
                'warehouse_id' => $warehouseId,
                'reference' => $reference !== '' ? $reference : null,
                'reason' => $reason,
                'quantities' => $quantities,
            ];
            if ($traceabilitySelections !== []) {
                $payload['traceability'] = $traceabilitySelections;
            }
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

            $existing = DB::table('operations_stock_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('request_key', $requestKey)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($existing->isNotEmpty()) {
                if (
                    $existing->contains(static fn (object $reservation): bool => $reservation->sale_order_id !== null)
                    || ! hash_equals((string) $existing->first()->request_payload_hash, $payloadHash)
                    || $existing->count() !== count($quantities)
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای رزرو دیگری استفاده شده است.',
                    ]);
                }

                return $existing->map(static fn (object $reservation): array => [
                    'id' => (int) $reservation->id,
                    'productId' => (int) $reservation->product_id,
                    'quantity' => (string) $reservation->quantity,
                    'status' => (string) $reservation->status,
                ])->values()->all();
            }

            $products = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', array_keys($quantities))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($quantities)) {
                throw ValidationException::withMessages([
                    'items' => 'یکی از کالاهای انتخاب‌شده متعلق به این Workspace نیست.',
                ]);
            }

            $records = [];
            $traceAllocationCount = 0;
            foreach ($itemsByProduct as $productId => $item) {
                $quantity = $item['quantity'];
                $product = $products->get($productId);
                if (! $product->track_inventory || $product->status !== 'active') {
                    throw ValidationException::withMessages([
                        'items' => 'فقط کالای فعال و قابل‌کنترل از نظر موجودی قابل رزرو است.',
                    ]);
                }

                $traceabilityAllocations = $this->inventoryTraceability->resolveReservationAllocations(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $productId,
                    $warehouseId,
                    $quantity,
                    [
                        'lot_number' => $item['lot_number'],
                        'serial_numbers' => $item['serial_numbers'],
                    ],
                );

                $balance = DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->first();

                if (! $balance) {
                    throw ValidationException::withMessages([
                        'stock' => 'برای یکی از کالاها در این انبار موجودی ثبت نشده است.',
                    ]);
                }

                $available = Decimal::subtract(
                    (string) $balance->quantity,
                    (string) ($balance->reserved_quantity ?? '0.0000'),
                );
                if (Decimal::compare($available, $quantity) < 0) {
                    throw ValidationException::withMessages([
                        'stock' => 'موجودی آزاد برای رزرو کامل اقلام کافی نیست.',
                    ]);
                }

                DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $balance->id)
                    ->update([
                        'reserved_quantity' => Decimal::add((string) $balance->reserved_quantity, $quantity),
                        'updated_at' => now(),
                    ]);

                $lineKey = hash('sha256', 'manual-stock-reservation:'.$requestKey.':'.$productId);
                $lineHash = hash('sha256', $payloadHash.'|'.$productId.'|'.$quantity);
                $reservationId = (int) DB::table('operations_stock_reservations')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'sale_order_id' => null,
                    'reference' => $reference !== '' ? $reference : null,
                    'reason' => $reason,
                    'quantity' => $quantity,
                    'status' => 'reserved',
                    'request_key' => $requestKey,
                    'request_payload_hash' => $payloadHash,
                    'idempotency_key' => $lineKey,
                    'payload_hash' => $lineHash,
                    'created_by' => $actor->getKey(),
                    'released_at' => null,
                    'consumed_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ($traceabilityAllocations as $allocation) {
                    DB::table('operations_stock_reservation_traceability_allocations')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'reservation_id' => $reservationId,
                        'traceability_unit_id' => $allocation['unit_id'],
                        'quantity' => $allocation['quantity'],
                        'created_by' => $actor->getKey(),
                        'created_at' => now(),
                    ]);
                }
                $traceAllocationCount += count($traceabilityAllocations);

                $eventIdempotencyKey = hash('sha256', 'manual-stock-reservation-created:'.$reservationId);
                $eventPayloadHash = hash('sha256', json_encode([
                    'actor_id' => $actor->getKey(),
                    'reservation_id' => $reservationId,
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'request_key' => $requestKey,
                    'traceability_allocations' => $traceabilityAllocations,
                ], JSON_THROW_ON_ERROR));

                DB::table('operations_stock_reservation_events')->insert([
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
                    'payload_hash' => $eventPayloadHash,
                    'occurred_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $records[] = [
                    'id' => $reservationId,
                    'productId' => (int) $productId,
                    'quantity' => $quantity,
                    'status' => 'reserved',
                ];
            }

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'operations.stock.manual_reserved',
                'operations_warehouse',
                $warehouseId,
                [
                    'branch_id' => $warehouse->branch_id === null ? null : (int) $warehouse->branch_id,
                    'reservation_count' => count($records),
                    'product_ids' => array_map('intval', array_keys($quantities)),
                    'traceability_allocation_count' => $traceAllocationCount,
                ],
            );

            return $records;
        });
    }

    public function releaseManualInventoryReservation(
        int $workspaceId,
        int $reservationId,
        User $actor,
        string $requestKey,
    ): void {
        $this->transitionManualInventoryReservation($workspaceId, $reservationId, $actor, $requestKey, 'released');
    }

    public function consumeManualInventoryReservation(
        int $workspaceId,
        int $reservationId,
        User $actor,
        string $requestKey,
    ): void {
        $this->transitionManualInventoryReservation($workspaceId, $reservationId, $actor, $requestKey, 'consumed');
    }

    private function transitionManualInventoryReservation(
        int $workspaceId,
        int $reservationId,
        User $actor,
        string $requestKey,
        string $nextStatus,
    ): void {
        if (! in_array($nextStatus, ['released', 'consumed'], true)
            || preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $requestKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'کلید عملیات رزرو معتبر نیست.',
            ]);
        }

        DB::transaction(function () use ($workspaceId, $reservationId, $actor, $requestKey, $nextStatus): void {
            $tenant = $this->currentTenant->require();
            $reservation = DB::table('operations_stock_reservations as reservations')
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.id', '=', 'reservations.warehouse_id')
                        ->on('warehouses.tenant_id', '=', 'reservations.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'reservations.workspace_id');
                })
                ->where('reservations.tenant_id', $tenant->getKey())
                ->where('reservations.workspace_id', $workspaceId)
                ->where('reservations.id', $reservationId)
                ->whereNull('reservations.sale_order_id')
                ->lockForUpdate()
                ->first([
                    'reservations.id',
                    'reservations.tenant_id',
                    'reservations.workspace_id',
                    'reservations.warehouse_id',
                    'reservations.product_id',
                    'reservations.quantity',
                    'reservations.status',
                    'reservations.reason',
                    'warehouses.branch_id',
                ]);
            abort_unless($reservation, 404);

            $branchIds = $reservation->branch_id === null ? [] : [(int) $reservation->branch_id];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'reservation_id' => $reservationId,
                'action' => $nextStatus,
            ], JSON_THROW_ON_ERROR));
            $eventIdempotencyKey = hash('sha256', 'manual-stock-reservation:'.$nextStatus.':'.$requestKey.':'.$reservationId);
            $priorEvent = DB::table('operations_stock_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $eventIdempotencyKey)
                ->first();

            if ($priorEvent) {
                if (! hash_equals((string) $priorEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای تغییر وضعیت رزرو دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            if ($reservation->status !== 'reserved') {
                throw ValidationException::withMessages([
                    'reservation' => 'فقط رزرو فعال قابل آزادسازی یا مصرف است.',
                ]);
            }

            $balance = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $reservation->warehouse_id)
                ->where('product_id', $reservation->product_id)
                ->lockForUpdate()
                ->first();

            if (
                ! $balance
                || Decimal::compare((string) ($balance->reserved_quantity ?? '0.0000'), (string) $reservation->quantity) < 0
            ) {
                throw ValidationException::withMessages([
                    'reservations' => 'مانده رزروشده انبار با سند رزرو سازگار نیست.',
                ]);
            }

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reservation->product_id)
                ->lockForUpdate()
                ->first();

            if (! $product || ! $product->track_inventory) {
                throw ValidationException::withMessages([
                    'product' => 'کالای رزروشده دیگر موجودی‌دار یا معتبر نیست.',
                ]);
            }

            $traceabilityAllocations = collect();
            if ($nextStatus === 'consumed' && ($product->tracking_mode ?? 'none') !== 'none') {
                $traceabilityAllocations = DB::table('operations_stock_reservation_traceability_allocations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('reservation_id', $reservationId)
                    ->orderBy('traceability_unit_id')
                    ->lockForUpdate()
                    ->get(['traceability_unit_id', 'quantity']);

                $allocatedQuantity = '0.0000';
                foreach ($traceabilityAllocations as $allocation) {
                    $allocatedQuantity = Decimal::add($allocatedQuantity, (string) $allocation->quantity);
                }

                if ($traceabilityAllocations->isEmpty()
                    || Decimal::compare($allocatedQuantity, (string) $reservation->quantity) !== 0) {
                    throw ValidationException::withMessages([
                        'reservation' => 'تخصیص بچ/سریال رزرو با مقدار سند سازگار نیست؛ مصرف تا رفع مغایرت متوقف شد.',
                    ]);
                }
            }

            $nextReserved = Decimal::subtract((string) $balance->reserved_quantity, (string) $reservation->quantity);
            DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $balance->id)
                ->update([
                    'reserved_quantity' => $nextReserved,
                    'updated_at' => now(),
                ]);

            $movementId = null;
            if ($nextStatus === 'consumed') {
                $movementIdempotencyKey = hash('sha256', 'manual-stock-reservation-movement:'.$requestKey.':'.$reservationId);
                $movementId = $this->applyStock(
                    $tenant->getKey(),
                    $workspace->getKey(),
                    (int) $reservation->product_id,
                    (int) $reservation->warehouse_id,
                    '-'.(string) $reservation->quantity,
                    $movementIdempotencyKey,
                    $actor->getKey(),
                    'adjustment',
                    'manual_stock_reservation',
                    $reservationId,
                    $reservation->reason,
                    null,
                    null,
                    (string) $reservation->quantity,
                    $product->unit_id === null ? null : (int) $product->unit_id,
                    '1',
                );

                if (($product->tracking_mode ?? 'none') !== 'none') {
                    $this->inventoryTraceability->consume(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $reservation->product_id,
                        (int) $reservation->warehouse_id,
                        $movementId,
                        (string) $reservation->quantity,
                        $actor,
                        'adjustment_out',
                        'manual_stock_reservation',
                        $reservationId,
                        null,
                        [
                            'reservation_id' => $reservationId,
                            'movement_reference_type' => 'manual_stock_reservation',
                            'movement_reference_id' => $reservationId,
                            'traceability_allocations' => $traceabilityAllocations
                                ->map(static fn (object $allocation): array => [
                                    'unit_id' => (int) $allocation->traceability_unit_id,
                                    'quantity' => (string) $allocation->quantity,
                                ])
                                ->all(),
                        ],
                    );
                }

                $this->audit(
                    $tenant->getKey(),
                    $workspace->getKey(),
                    $actor->getKey(),
                    'operations.stock.manual_reservation_consumed',
                    'operations_stock_reservation',
                    $reservationId,
                    [
                        'branch_id' => $reservation->branch_id === null ? null : (int) $reservation->branch_id,
                        'movement_id' => $movementId,
                        'product_id' => (int) $reservation->product_id,
                        'quantity' => (string) $reservation->quantity,
                        'traceability_allocation_count' => $traceabilityAllocations->count(),
                    ],
                );
            }

            DB::table('operations_stock_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reservationId)
                ->update([
                    'status' => $nextStatus,
                    $nextStatus === 'released' ? 'released_at' : 'consumed_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('operations_stock_reservation_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'reservation_id' => $reservationId,
                'actor_user_id' => $actor->getKey(),
                'from_status' => 'reserved',
                'to_status' => $nextStatus,
                'event_key' => $nextStatus,
                'request_key' => $requestKey,
                'request_payload_hash' => $payloadHash,
                'idempotency_key' => $eventIdempotencyKey,
                'payload_hash' => $payloadHash,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($nextStatus === 'released') {
                $this->audit(
                    $tenant->getKey(),
                    $workspace->getKey(),
                    $actor->getKey(),
                    'operations.stock.manual_reservation_released',
                    'operations_stock_reservation',
                    $reservationId,
                    [
                        'branch_id' => $reservation->branch_id === null ? null : (int) $reservation->branch_id,
                        'product_id' => (int) $reservation->product_id,
                        'quantity' => (string) $reservation->quantity,
                    ],
                );
            }
        });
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
                $this->inventoryTraceability->assertBalance(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $data['product_id'],
                    (int) $data['warehouse_id'],
                    (string) $balance->quantity,
                );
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
            $movementId = $this->applyStock(
                $tenant->id, $workspace->id, (int) $data['product_id'], (int) $data['warehouse_id'],
                $delta, $data['idempotency_key'], $actor->id, 'adjustment', 'manual_adjustment', null, $reason,
                $unitCost, $currency, (string) $data['quantity'], (int) $conversion['source_unit']->id, $conversion['factor'],
            );
            if ($data['direction'] === 'in') {
                $this->inventoryTraceability->registerInbound(
                    (int) $tenant->getKey(), (int) $workspace->getKey(),
                    (int) $data['product_id'], (int) $data['warehouse_id'],
                    $movementId, $baseQuantity, $actor,
                    'manual_adjustment', null, null, $data,
                );
            } else {
                $traceabilityFilters = [];
                $trackingMode = (string) ($product->tracking_mode ?? 'none');

                if ($trackingMode === 'serial') {
                    $serialInput = $data['serial_numbers'] ?? null;
                    $serialNumbers = is_array($serialInput)
                        ? array_values(array_map(static fn ($serial): string => trim((string) $serial), $serialInput))
                        : [];
                    $serialNumbers = array_values(array_filter($serialNumbers, static fn (string $serial): bool => $serial !== ''));
                    $invalidSerial = count(array_unique($serialNumbers)) !== count($serialNumbers);
                    foreach ($serialNumbers as $serialNumber) {
                        if (mb_strlen($serialNumber) > 100) {
                            $invalidSerial = true;
                            break;
                        }
                    }

                    if (
                        Decimal::compare($baseQuantity, (string) ((int) $baseQuantity)) !== 0
                        || count($serialNumbers) !== (int) $baseQuantity
                        || $invalidSerial
                    ) {
                        throw ValidationException::withMessages([
                            'serial_numbers' => 'برای خروج کالای سریالی، دقیقاً یک شماره‌سریال یکتا برای هر واحد وارد کنید.',
                        ]);
                    }

                    $traceabilityFilters['serial_numbers'] = $serialNumbers;
                } elseif ($trackingMode === 'lot' && filled($data['lot_number'] ?? null)) {
                    $traceabilityFilters['lot_number'] = trim((string) $data['lot_number']);
                }

                $this->inventoryTraceability->consume(
                    (int) $tenant->getKey(), (int) $workspace->getKey(),
                    (int) $data['product_id'], (int) $data['warehouse_id'],
                    $movementId, $baseQuantity, $actor,
                    'adjustment_out', 'manual_adjustment', null, null,
                    $traceabilityFilters,
                );
            }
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

            $outMovementId = $this->applyStock(
                $tenant->id, $workspace->id, $productId, $fromWarehouseId,
                '-'.$quantity, hash('sha256', $idempotencyKey.':out'), $actor->id,
                'transfer_out', 'warehouse_transfer', $transferId, $reason, null, null,
                $enteredQuantity, (int) $conversion['source_unit']->id, $conversion['factor'],
            );
            $inMovementId = $this->applyStock(
                $tenant->id, $workspace->id, $productId, $toWarehouseId,
                $quantity, hash('sha256', $idempotencyKey.':in'), $actor->id,
                'transfer_in', 'warehouse_transfer', $transferId, $reason, $transferUnitCost, $transferCurrency,
                $enteredQuantity, (int) $conversion['source_unit']->id, $conversion['factor'],
            );
            $this->inventoryTraceability->transfer(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $productId,
                $fromWarehouseId, $toWarehouseId, $outMovementId, $inMovementId,
                $quantity, $actor, 'warehouse_transfer', $transferId,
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

    /**
     * Return the warehouses and sessions visible to the current inventory operator.
     * During counting, this read model exposes only whether the active round is done;
     * it never returns system or prior-round quantities.
     *
     * @return array<string,mixed>
     */
    public function stagedStocktakeIndexData(int $workspaceId, User $actor): array
    {
        $page = $this->pageData($workspaceId, $actor, 'inventory');
        $tenant = $this->currentTenant->require();
        $warehouses = collect($page['records']['warehouses'] ?? []);
        $visibleWarehouseIds = $warehouses->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $manageableBranchIds = array_map('intval', $page['inventoryManageBranchIds'] ?? []);
        $canManageWorkspace = (bool) ($page['canManage'] ?? false);
        $canManageInventory = (bool) ($page['canManageInventory'] ?? false);
        $canManageWarehouse = static fn ($warehouse): bool => $canManageInventory
            && ($canManageWorkspace
                || ($warehouse->branch_id !== null
                    && in_array((int) $warehouse->branch_id, $manageableBranchIds, true)));

        $manageableWarehouses = $warehouses
            ->filter(static fn ($warehouse): bool => $warehouse->status === 'active')
            ->filter($canManageWarehouse)
            ->map(static fn ($warehouse): array => [
                'id' => (int) $warehouse->id,
                'name' => (string) $warehouse->name,
                'branchName' => $warehouse->branch_name,
            ])->values()->all();

        $sessions = collect();
        if ($visibleWarehouseIds !== []) {
            $sessions = DB::table('operations_stocktake_sessions as sessions')
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.id', '=', 'sessions.warehouse_id')
                        ->on('warehouses.tenant_id', '=', 'sessions.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'sessions.workspace_id');
                })
                ->join('users', 'users.id', '=', 'sessions.created_by')
                ->where('sessions.tenant_id', $tenant->getKey())
                ->where('sessions.workspace_id', $workspaceId)
                ->whereIn('sessions.warehouse_id', $visibleWarehouseIds)
                ->orderByDesc('sessions.created_at')
                ->limit(100)
                ->get([
                    'sessions.id',
                    'sessions.warehouse_id',
                    'sessions.reason',
                    'sessions.rounds_required',
                    'sessions.active_round',
                    'sessions.count_basis',
                    'sessions.variance_threshold_percentage',
                    'sessions.status',
                    'sessions.item_count',
                    'sessions.approved_count',
                    'sessions.created_at',
                    'sessions.completed_at',
                    'warehouses.name as warehouse_name',
                    'warehouses.branch_id',
                    'users.name as creator_name',
                ])
                ->map(function ($session) use ($canManageWorkspace, $canManageInventory, $manageableBranchIds): array {
                    $sessionCanManage = $canManageInventory
                        && ($canManageWorkspace
                            || ($session->branch_id !== null
                                && in_array((int) $session->branch_id, $manageableBranchIds, true)));

                    return [
                        'id' => (int) $session->id,
                        'warehouseId' => (int) $session->warehouse_id,
                        'warehouseName' => (string) $session->warehouse_name,
                        'reason' => (string) $session->reason,
                        'roundsRequired' => (int) $session->rounds_required,
                        'activeRound' => (int) $session->active_round,
                        'countBasis' => (string) $session->count_basis,
                        'varianceThresholdPercentage' => $session->variance_threshold_percentage === null ? null : (string) $session->variance_threshold_percentage,
                        'status' => (string) $session->status,
                        'itemCount' => (int) $session->item_count,
                        'approvedCount' => (int) $session->approved_count,
                        'createdAt' => (string) $session->created_at,
                        'completedAt' => $session->completed_at,
                        'creatorName' => (string) $session->creator_name,
                        'canManage' => $sessionCanManage,
                    ];
                })->values();
        }

        return [
            'workspace' => $page['workspace'],
            'warehouses' => $manageableWarehouses,
            'sessions' => $sessions->all(),
            'canCreate' => $canManageInventory && $manageableWarehouses !== [],
        ];
    }

    /**
     * Show one staged session. Count values are withheld from every reader until
     * the session enters review; completed sessions retain their approved history.
     *
     * @return array<string,mixed>
     */
    public function stagedStocktakeShowData(int $workspaceId, int $sessionId, User $actor, ?string $scan = null): array
    {
        $page = $this->pageData($workspaceId, $actor, 'inventory');
        $tenant = $this->currentTenant->require();
        $warehouses = collect($page['records']['warehouses'] ?? []);
        $visibleWarehouseIds = $warehouses->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        abort_unless($visibleWarehouseIds !== [], 404);

        $session = DB::table('operations_stocktake_sessions as sessions')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'sessions.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'sessions.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'sessions.workspace_id');
            })
            ->join('users as creators', 'creators.id', '=', 'sessions.created_by')
            ->where('sessions.tenant_id', $tenant->getKey())
            ->where('sessions.workspace_id', $workspaceId)
            ->where('sessions.id', $sessionId)
            ->whereIn('sessions.warehouse_id', $visibleWarehouseIds)
            ->first([
                'sessions.*',
                'warehouses.name as warehouse_name',
                'warehouses.branch_id',
                'creators.name as creator_name',
            ]);

        abort_unless($session, 404);

        $canManage = (bool) ($page['canManageInventory'] ?? false)
            && ((bool) ($page['canManage'] ?? false)
                || ($session->branch_id !== null
                    && in_array((int) $session->branch_id, array_map('intval', $page['inventoryManageBranchIds'] ?? []), true)));

        $scan = trim((string) $scan);
        $itemsQuery = DB::table('operations_stocktake_session_items as items')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'items.product_id')
                    ->on('products.tenant_id', '=', 'items.tenant_id')
                    ->on('products.workspace_id', '=', 'items.workspace_id');
            })
            ->where('items.tenant_id', $tenant->getKey())
            ->where('items.workspace_id', $workspaceId)
            ->where('items.session_id', $sessionId)
            ->select([
                'items.*',
                'products.tracking_mode as product_tracking_mode',
                'products.requires_expiry_date as product_requires_expiry_date',
            ]);

        if ($scan !== '') {
            $barcodeExists = (clone $itemsQuery)
                ->where('items.barcode_snapshot', $scan)
                ->exists();
            $itemsQuery->where($barcodeExists ? 'items.barcode_snapshot' : 'items.sku_snapshot', $scan);
        }

        $items = $itemsQuery
            ->orderBy('items.product_name_snapshot')
            ->orderBy('items.id')
            ->paginate(50)
            ->withQueryString();

        $itemIds = collect($items->items())->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $roundCounts = collect();
        $countedInActiveRound = collect();

        if ($itemIds !== []) {
            if ($session->status === 'counting') {
                $countedInActiveRound = DB::table('operations_stocktake_session_counts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspaceId)
                    ->whereIn('session_item_id', $itemIds)
                    ->where('round_number', (int) $session->active_round)
                    ->pluck('session_item_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->flip();
            } elseif (($session->status === 'review' && $canManage) || $session->status === 'completed') {
                $roundCounts = DB::table('operations_stocktake_session_counts as counts')
                    ->join('users', 'users.id', '=', 'counts.counted_by')
                    ->leftJoin('operations_units as units', function ($join): void {
                        $join->on('units.id', '=', 'counts.entered_unit_id')
                            ->on('units.tenant_id', '=', 'counts.tenant_id')
                            ->on('units.workspace_id', '=', 'counts.workspace_id');
                    })
                    ->where('counts.tenant_id', $tenant->getKey())
                    ->where('counts.workspace_id', $workspaceId)
                    ->whereIn('counts.session_item_id', $itemIds)
                    ->orderBy('counts.round_number')
                    ->get([
                        'counts.session_item_id',
                        'counts.round_number',
                        'counts.counted_quantity',
                        'counts.entered_quantity',
                        'counts.note',
                        'counts.counted_at',
                        'users.name as counter_name',
                        'units.name as unit_name',
                        'units.symbol as unit_symbol',
                    ])->groupBy('session_item_id');
            }
        }

        $items = $items->through(function ($item) use ($session, $canManage, $countedInActiveRound, $roundCounts): array {
            $showValues = ($session->status === 'review' && $canManage) || $session->status === 'completed';
            $counts = $showValues
                ? ($roundCounts->get($item->id) ?? collect())->map(static fn ($count): array => [
                    'round' => (int) $count->round_number,
                    'quantity' => (string) $count->counted_quantity,
                    'enteredQuantity' => (string) $count->entered_quantity,
                    'unitName' => $count->unit_name,
                    'unitSymbol' => $count->unit_symbol,
                    'note' => $count->note,
                    'countedAt' => (string) $count->counted_at,
                    'counterName' => (string) $count->counter_name,
                ])->values()->all()
                : [];
            $averageCountedQuantity = null;
            $variance = ['difference' => null, 'percentage' => null, 'exceeded' => false];

            if ($counts !== []) {
                $totalCounted = array_reduce(
                    $counts,
                    static fn (string $total, array $count): string => Decimal::add($total, $count['quantity']),
                    '0.0000',
                );
                $averageCountedQuantity = Decimal::divideByInteger($totalCounted, count($counts));
                $variance = $this->stagedStocktakeVariance(
                    (string) $item->system_quantity_snapshot,
                    $averageCountedQuantity,
                    $session->variance_threshold_percentage === null ? null : (string) $session->variance_threshold_percentage,
                );
            }

            return [
                'id' => (int) $item->id,
                'productId' => (int) $item->product_id,
                'roundNumber' => (int) $session->active_round,
                'name' => (string) $item->product_name_snapshot,
                'sku' => $item->sku_snapshot,
                'barcode' => $item->barcode_snapshot,
                'trackingMode' => (string) ($item->product_tracking_mode ?? 'none'),
                'requiresExpiryDate' => (bool) ($item->product_requires_expiry_date ?? false),
                'unitId' => $item->unit_id_snapshot === null ? null : (int) $item->unit_id_snapshot,
                'unitName' => $item->unit_name_snapshot,
                'unitSymbol' => $item->unit_symbol_snapshot,
                'systemQuantity' => $showValues ? (string) $item->system_quantity_snapshot : null,
                'countedInActiveRound' => $session->status === 'counting'
                    ? $countedInActiveRound->has((int) $item->id)
                    : false,
                'roundCounts' => $counts,
                'averageCountedQuantity' => $averageCountedQuantity,
                'varianceDifference' => $variance['difference'],
                'variancePercentage' => $variance['percentage'],
                'varianceExceeded' => $variance['exceeded'],
                'finalQuantity' => $showValues && $item->final_quantity !== null ? (string) $item->final_quantity : null,
                'finalNote' => $showValues ? $item->final_note : null,
                'revision' => (int) $item->revision,
                'approvedAt' => $showValues ? $item->approved_at : null,
            ];
        });

        $events = DB::table('operations_stocktake_session_events as events')
            ->leftJoin('users', 'users.id', '=', 'events.actor_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspaceId)
            ->where('events.session_id', $sessionId)
            ->orderByDesc('events.revision')
            ->limit(40)
            ->get([
                'events.id',
                'events.revision',
                'events.event_type',
                'events.payload',
                'events.created_at',
                'users.name as actor_name',
            ])->map(function ($event) use ($session, $canManage): array {
                $payload = is_string($event->payload)
                    ? (json_decode($event->payload, true) ?: [])
                    : ($event->payload ?? []);
                if ($session->status === 'review' && ! $canManage) {
                    $payload = [];
                }

                return [
                    'id' => (int) $event->id,
                    'revision' => (int) $event->revision,
                    'type' => (string) $event->event_type,
                    'payload' => $payload,
                    'createdAt' => (string) $event->created_at,
                    'actorName' => (string) ($event->actor_name ?? 'سامانه'),
                ];
            })->values()->all();

        return [
            'workspace' => $page['workspace'],
            'session' => [
                'id' => (int) $session->id,
                'warehouseId' => (int) $session->warehouse_id,
                'warehouseName' => (string) $session->warehouse_name,
                'reason' => (string) $session->reason,
                'roundsRequired' => (int) $session->rounds_required,
                'countBasis' => (string) $session->count_basis,
                'varianceThresholdPercentage' => $session->variance_threshold_percentage === null ? null : (string) $session->variance_threshold_percentage,
                'activeRound' => (int) $session->active_round,
                'activeRoundCount' => DB::table('operations_stocktake_session_counts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspaceId)
                    ->where('session_id', $sessionId)
                    ->where('round_number', (int) $session->active_round)
                    ->count(),
                'status' => (string) $session->status,
                'itemCount' => (int) $session->item_count,
                'approvedCount' => (int) $session->approved_count,
                'revision' => (int) $session->revision,
                'creatorName' => (string) $session->creator_name,
                'createdAt' => (string) $session->created_at,
                'completedAt' => $session->completed_at,
            ],
            'items' => $items,
            'scanQuery' => $scan !== '' ? $scan : null,
            'scanFound' => $scan !== '' ? $items->total() > 0 : null,
            'events' => $events,
            'canManage' => $canManage,
        ];
    }

    /**
     * Create a blind-count session for the active inventory catalogue in one
     * warehouse. Stock is not adjusted while any count round is being collected.
     *
     * @param  array<string,mixed>  $data
     */
    public function createStagedStocktake(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data): int {
            $warehouseId = filter_var($data['warehouse_id'] ?? null, FILTER_VALIDATE_INT);
            $roundsRequired = filter_var($data['rounds_required'] ?? null, FILTER_VALIDATE_INT);
            $countBasis = trim((string) ($data['count_basis'] ?? 'all_tracked'));
            $thresholdRaw = trim((string) ($data['variance_threshold_percentage'] ?? ''));
            $varianceThreshold = null;
            $reason = trim((string) ($data['reason'] ?? ''));
            $clientKey = trim((string) ($data['idempotency_key'] ?? ''));

            if ($warehouseId === false || $warehouseId < 1) {
                throw ValidationException::withMessages(['warehouse_id' => 'انبار معتبر انتخاب کنید.']);
            }
            if (! in_array($roundsRequired, [1, 2, 3], true)) {
                throw ValidationException::withMessages(['rounds_required' => 'تعداد دورهای شمارش باید بین ۱ تا ۳ باشد.']);
            }
            if (! in_array($countBasis, ['all_tracked', 'non_zero_stock'], true)) {
                throw ValidationException::withMessages(['count_basis' => 'دامنه اقلام قابل شمارش معتبر نیست.']);
            }
            if ($thresholdRaw !== '') {
                if (preg_match('/^(?:0|[1-9][0-9]{0,3})(?:\\.[0-9]{1,2})?$/D', $thresholdRaw) !== 1) {
                    throw ValidationException::withMessages(['variance_threshold_percentage' => 'آستانه اختلاف باید عددی با حداکثر دو رقم اعشار باشد.']);
                }
                $varianceThreshold = Decimal::add($thresholdRaw, '0');
                if (Decimal::compare($varianceThreshold, '1000') > 0) {
                    throw ValidationException::withMessages(['variance_threshold_percentage' => 'آستانه اختلاف نمی‌تواند بیشتر از ۱۰۰۰ درصد باشد.']);
                }
            }
            if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
                throw ValidationException::withMessages(['reason' => 'علت موجودی‌گیری باید بین ۳ تا ۲۵۵ نویسه باشد.']);
            }
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $clientKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'کلید تکرار درخواست معتبر نیست.']);
            }

            $branchIds = $this->branchIdsForWarehouses($workspaceId, [$warehouseId], requireActive: true) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $payloadHash = hash('sha256', json_encode([
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'warehouse_id' => $warehouseId,
                'rounds_required' => $roundsRequired,
                'count_basis' => $countBasis,
                'variance_threshold_percentage' => $varianceThreshold,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $existing = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $clientKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای جلسه دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            $productQuery = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->where('type', 'product')
                ->where('track_inventory', true);

            if ($countBasis === 'non_zero_stock') {
                $productQuery->whereExists(function ($query) use ($tenant, $workspace, $warehouseId): void {
                    $query->selectRaw('1')
                        ->from('operations_stock_balances as balances')
                        ->whereColumn('balances.product_id', 'operations_products.id')
                        ->where('balances.tenant_id', $tenant->getKey())
                        ->where('balances.workspace_id', $workspace->getKey())
                        ->where('balances.warehouse_id', $warehouseId)
                        ->where('balances.quantity', '<>', '0.0000');
                });
            }

            $products = $productQuery
                ->orderBy('id')
                ->limit(5001)
                ->lockForUpdate()
                ->get([
                    'id',
                    'name',
                    'sku',
                    'barcode',
                    'unit_id',
                ]);

            if ($products->isEmpty()) {
                throw ValidationException::withMessages(['warehouse_id' => 'کالای قابل‌شمارش فعالی در این فضای کاری وجود ندارد.']);
            }
            if ($products->count() > 5000) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'تعداد کالاهای قابل‌شمارش بیش از سقف ۵۰۰۰ قلم است؛ از انبار یا دامنه کوچک‌تری استفاده کنید.',
                ]);
            }

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $warehouseId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $warehouse) {
                throw ValidationException::withMessages(['warehouse_id' => 'انبار فعال متعلق به همین فضای کاری انتخاب کنید.']);
            }

            $unitIds = $products->pluck('unit_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->all();
            $units = $unitIds === []
                ? collect()
                : DB::table('operations_units')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('id', $unitIds)
                    ->get(['id', 'name', 'symbol'])
                    ->keyBy('id');

            $now = now();
            $zeroBalanceRows = $products->map(static fn ($product): array => [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $warehouseId,
                'product_id' => $product->id,
                'quantity' => '0.0000',
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            foreach (array_chunk($zeroBalanceRows, 500) as $chunk) {
                DB::table('operations_stock_balances')->insertOrIgnore($chunk);
            }

            $balances = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $warehouseId)
                ->whereIn('product_id', $products->pluck('id')->all())
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get(['product_id', 'quantity', 'updated_at'])
                ->keyBy('product_id');

            $lastMovementIds = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $warehouseId)
                ->whereIn('product_id', $products->pluck('id')->all())
                ->groupBy('product_id')
                ->selectRaw('product_id, MAX(id) AS last_movement_id')
                ->pluck('last_movement_id', 'product_id')
                ->map(static fn ($id): int => (int) $id);

            $sessionId = (int) DB::table('operations_stocktake_sessions')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $warehouseId,
                'reason' => $reason,
                'rounds_required' => $roundsRequired,
                'count_basis' => $countBasis,
                'variance_threshold_percentage' => $varianceThreshold,
                'active_round' => 1,
                'status' => 'counting',
                'item_count' => $products->count(),
                'approved_count' => 0,
                'revision' => 1,
                'idempotency_key' => $clientKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $rows = $products->map(function ($product) use ($tenant, $workspace, $sessionId, $balances, $units, $lastMovementIds, $now): array {
                $balance = $balances->get($product->id);
                $unit = $units->get($product->unit_id);

                return [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'session_id' => $sessionId,
                    'product_id' => $product->id,
                    'product_name_snapshot' => (string) $product->name,
                    'sku_snapshot' => $product->sku,
                    'barcode_snapshot' => $product->barcode,
                    'unit_id_snapshot' => $product->unit_id,
                    'unit_name_snapshot' => $unit?->name,
                    'unit_symbol_snapshot' => $unit?->symbol,
                    'system_quantity_snapshot' => (string) ($balance->quantity ?? '0.0000'),
                    'system_balance_updated_at' => $balance?->updated_at,
                    'system_last_movement_id_snapshot' => $lastMovementIds->get($product->id),
                    'revision' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            })->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('operations_stocktake_session_items')->insert($chunk);
            }

            $this->recordStagedStocktakeEvent($sessionId, (int) $tenant->getKey(), (int) $workspace->getKey(), $actor, 1, 'created', [
                'warehouse_id' => $warehouseId,
                'item_count' => $products->count(),
                'rounds_required' => $roundsRequired,
                'count_basis' => $countBasis,
                'variance_threshold_percentage' => $varianceThreshold,
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'operations.inventory.staged_stocktake_created', 'operations_stocktake_session', $sessionId, [
                'branch_ids' => $branchIds,
                'warehouse_id' => $warehouseId,
                'item_count' => $products->count(),
                'rounds_required' => $roundsRequired,
                'count_basis' => $countBasis,
                'variance_threshold_percentage' => $varianceThreshold,
            ]);

            return $sessionId;
        });
    }

    /**
     * Submit one blind count for the active round. The stored count is normalized
     * to the product stock unit; previous round quantities are never read here.
     *
     * @param  array<string,mixed>  $data
     */
    public function recordStagedStocktakeCount(int $workspaceId, int $sessionId, int $itemId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $sessionId, $itemId, $actor, $data): void {
            $tenant = $this->currentTenant->require();
            $preSession = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $sessionId)
                ->first(['warehouse_id']);

            abort_unless($preSession, 404);
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [(int) $preSession->warehouse_id], requireActive: false) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);

            $session = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            abort_unless($session, 404);
            $clientKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $clientKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'کلید تکرار درخواست معتبر نیست.']);
            }

            try {
                $enteredQuantity = Decimal::add(trim((string) ($data['counted_quantity'] ?? '')), '0');
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['counted_quantity' => 'مقدار شمارش‌شده معتبر نیست.']);
            }
            if (Decimal::compare($enteredQuantity, '0') < 0) {
                throw ValidationException::withMessages(['counted_quantity' => 'مقدار شمارش‌شده نمی‌تواند منفی باشد.']);
            }

            $item = DB::table('operations_stocktake_session_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_id', $sessionId)
                ->where('id', $itemId)
                ->lockForUpdate()
                ->first();

            if (! $item) {
                abort(404);
            }

            $note = filled($data['note'] ?? null) ? trim((string) $data['note']) : null;
            if ($note !== null && mb_strlen($note) > 255) {
                throw ValidationException::withMessages(['note' => 'یادداشت حداکثر ۲۵۵ نویسه است.']);
            }

            // The request key is stable across round advancement. This makes a
            // network retry after round completion resolve to its original count
            // rather than being interpreted as a count for the next round.
            $keyHash = hash('sha256', implode('|', [
                $tenant->getKey(),
                $workspace->getKey(),
                $sessionId,
                $itemId,
                $clientKey,
            ]));
            $existingByKey = DB::table('operations_stocktake_session_counts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $keyHash)
                ->first();

            if ($existingByKey) {
                $requestedUnitId = isset($data['unit_id']) && $data['unit_id'] !== ''
                    ? (int) $data['unit_id']
                    : (int) $existingByKey->entered_unit_id;
                $matches = Decimal::compare((string) $existingByKey->entered_quantity, $enteredQuantity) === 0
                    && (int) $existingByKey->entered_unit_id === $requestedUnitId
                    && (string) ($existingByKey->note ?? '') === (string) ($note ?? '')
                    && (int) $existingByKey->counted_by === (int) $actor->getKey();

                if (! $matches) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای محتوای متفاوتی استفاده شده است.',
                    ]);
                }

                return;
            }

            if ($session->status !== 'counting') {
                throw ValidationException::withMessages(['session' => 'این جلسه در وضعیت شمارش قرار ندارد.']);
            }

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $item->product_id)
                ->where('status', 'active')
                ->where('type', 'product')
                ->where('track_inventory', true)
                ->lockForUpdate()
                ->first();

            if (! $product) {
                throw ValidationException::withMessages(['item' => 'کالای این قلم دیگر فعال یا قابل‌کنترل از نظر موجودی نیست.']);
            }

            $unitId = isset($data['unit_id']) && $data['unit_id'] !== ''
                ? (int) $data['unit_id']
                : null;
            $conversion = app(MeasurementUnitConversionService::class)->toStockUnit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $product,
                $enteredQuantity,
                $unitId,
                'inventory',
            );

            $roundNumber = (int) $session->active_round;
            $payloadHash = hash('sha256', json_encode([
                'session_id' => $sessionId,
                'item_id' => $itemId,
                'round_number' => $roundNumber,
                'counted_quantity' => $conversion['quantity'],
                'entered_quantity' => $enteredQuantity,
                'entered_unit_id' => (int) $conversion['source_unit']->id,
                'note' => $note,
                'actor_id' => (int) $actor->getKey(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $existingRound = DB::table('operations_stocktake_session_counts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_item_id', $itemId)
                ->where('round_number', $roundNumber)
                ->exists();

            if ($existingRound) {
                throw ValidationException::withMessages([
                    'counted_quantity' => 'این قلم در دور جاری قبلاً شمارش شده است؛ برای اصلاح، جلسه جدید ایجاد کنید.',
                ]);
            }

            $now = now();
            DB::table('operations_stocktake_session_counts')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'session_id' => $sessionId,
                'session_item_id' => $itemId,
                'round_number' => $roundNumber,
                'counted_quantity' => $conversion['quantity'],
                'entered_quantity' => $enteredQuantity,
                'entered_unit_id' => $conversion['source_unit']->id,
                'unit_conversion_factor' => $conversion['factor'],
                'note' => $note,
                'idempotency_key' => $keyHash,
                'payload_hash' => $payloadHash,
                'counted_by' => $actor->getKey(),
                'counted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $revision = (int) $session->revision + 1;
            DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->where('revision', $session->revision)
                ->update(['revision' => $revision, 'updated_at' => $now]);

            $this->recordStagedStocktakeEvent($sessionId, (int) $tenant->getKey(), (int) $workspace->getKey(), $actor, $revision, 'item_counted', [
                'item_id' => $itemId,
                'round_number' => $roundNumber,
            ], hash('sha256', 'count-event:'.$keyHash));
        });
    }

    /**
     * Advance a blind count round only after every snapshotted product has a count.
     */
    public function completeStagedStocktakeRound(int $workspaceId, int $sessionId, User $actor, int $expectedRevision): void
    {
        DB::transaction(function () use ($workspaceId, $sessionId, $actor, $expectedRevision): void {
            $tenant = $this->currentTenant->require();
            $preSession = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $sessionId)
                ->first(['warehouse_id']);

            abort_unless($preSession, 404);
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [(int) $preSession->warehouse_id], requireActive: false) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);

            $session = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            if (! $session || $session->status !== 'counting') {
                throw ValidationException::withMessages(['session' => 'این جلسه در وضعیت شمارش قرار ندارد.']);
            }
            if ((int) $session->revision !== $expectedRevision) {
                throw ValidationException::withMessages(['revision' => 'جلسه هم‌زمان تغییر کرده است؛ صفحه را تازه‌سازی کنید.']);
            }

            $roundCount = DB::table('operations_stocktake_session_counts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_id', $sessionId)
                ->where('round_number', $session->active_round)
                ->count();

            if ($roundCount !== (int) $session->item_count) {
                throw ValidationException::withMessages([
                    'round' => sprintf('برای پایان این دور، همه اقلام باید شمارش شوند؛ %d از %d ثبت شده است.', $roundCount, $session->item_count),
                ]);
            }

            $revision = (int) $session->revision + 1;
            $nextRound = (int) $session->active_round + 1;
            $isLastRound = $nextRound > (int) $session->rounds_required;
            DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->update([
                    'active_round' => $isLastRound ? (int) $session->active_round : $nextRound,
                    'status' => $isLastRound ? 'review' : 'counting',
                    'revision' => $revision,
                    'updated_at' => now(),
                ]);

            $this->recordStagedStocktakeEvent(
                $sessionId,
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $actor,
                $revision,
                $isLastRound ? 'counting_completed' : 'round_completed',
                ['round_number' => (int) $session->active_round, 'item_count' => $roundCount],
            );
        });
    }

    /**
     * Approve a reconciled physical quantity for one item. The explanation is
     * retained even when all rounds agree, so the final review has attribution.
     *
     * @param  array<string,mixed>  $data
     */
    public function approveStagedStocktakeItem(
        int $workspaceId,
        int $sessionId,
        int $itemId,
        User $actor,
        array $data,
    ): void {
        DB::transaction(function () use ($workspaceId, $sessionId, $itemId, $actor, $data): void {
            $tenant = $this->currentTenant->require();
            $preSession = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $sessionId)
                ->first(['warehouse_id']);

            abort_unless($preSession, 404);
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [(int) $preSession->warehouse_id], requireActive: false) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);

            $session = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            if (! $session || $session->status !== 'review') {
                throw ValidationException::withMessages(['session' => 'این جلسه در مرحله بازبینی نیست.']);
            }

            $item = DB::table('operations_stocktake_session_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_id', $sessionId)
                ->where('id', $itemId)
                ->lockForUpdate()
                ->first();

            if (! $item) {
                abort(404);
            }

            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $item->product_id)
                ->lockForUpdate()
                ->first(['id', 'barcode', 'tracking_mode', 'requires_expiry_date']);
            if (! $product) {
                throw ValidationException::withMessages(['item' => 'کالای این قلم دیگر در فضای کاری وجود ندارد.']);
            }

            try {
                $finalQuantity = Decimal::add(trim((string) ($data['final_quantity'] ?? '')), '0');
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['final_quantity' => 'مقدار نهایی معتبر نیست.']);
            }

            if (Decimal::compare($finalQuantity, '0') < 0) {
                throw ValidationException::withMessages(['final_quantity' => 'مقدار نهایی نمی‌تواند منفی باشد.']);
            }
            $traceability = $this->normalizeStocktakeTraceability(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $product,
                (string) $item->system_quantity_snapshot,
                $finalQuantity,
                $data,
            );

            $note = trim((string) ($data['final_note'] ?? ''));
            if (mb_strlen($note) < 3 || mb_strlen($note) > 500) {
                throw ValidationException::withMessages(['final_note' => 'شرح بازبینی باید بین ۳ تا ۵۰۰ نویسه باشد.']);
            }
            $variance = $this->stagedStocktakeVariance(
                (string) $item->system_quantity_snapshot,
                $finalQuantity,
                $session->variance_threshold_percentage === null ? null : (string) $session->variance_threshold_percentage,
            );
            if ($variance['exceeded'] && mb_strlen($note) < 20) {
                throw ValidationException::withMessages([
                    'final_note' => 'برای تأیید اختلاف بالاتر از آستانه، توجیه مستند حداقل ۲۰ نویسه‌ای لازم است.',
                ]);
            }

            $clientKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $clientKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'کلید تکرار درخواست معتبر نیست.']);
            }

            $counts = DB::table('operations_stocktake_session_counts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_item_id', $itemId)
                ->orderBy('round_number')
                ->get(['round_number', 'counted_quantity']);

            if ($counts->count() !== (int) $session->rounds_required) {
                throw ValidationException::withMessages(['item' => 'تعداد دورهای شمارش این قلم کامل نیست.']);
            }

            $payloadHash = hash('sha256', json_encode([
                'session_id' => $sessionId,
                'item_id' => $itemId,
                'final_quantity' => $finalQuantity,
                'final_note' => $note,
                'traceability' => $traceability,
                'actor_id' => (int) $actor->getKey(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $idempotencyKey = hash('sha256', implode('|', [
                $tenant->getKey(),
                $workspace->getKey(),
                $sessionId,
                $itemId,
                'approval',
                $clientKey,
            ]));

            $existingEvent = DB::table('operations_stocktake_session_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                $existingPayload = is_string($existingEvent->payload)
                    ? (json_decode($existingEvent->payload, true) ?: [])
                    : ($existingEvent->payload ?? []);
                if (! hash_equals((string) ($existingPayload['request_hash'] ?? ''), $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای بازبینی دیگری استفاده شده است.']);
                }

                return;
            }

            if ($item->approved_at !== null) {
                throw ValidationException::withMessages(['item' => 'این قلم قبلاً بازبینی و تأیید شده است.']);
            }
            if ((int) ($data['revision'] ?? 0) !== (int) $item->revision) {
                throw ValidationException::withMessages(['revision' => 'اطلاعات قلم هم‌زمان تغییر کرده است؛ صفحه را تازه‌سازی کنید.']);
            }

            $now = now();
            DB::table('operations_stocktake_session_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_id', $sessionId)
                ->where('id', $itemId)
                ->update([
                    'final_quantity' => $finalQuantity,
                    'final_note' => $note,
                    'revision' => (int) $item->revision + 1,
                    'approved_by' => $actor->getKey(),
                    'approved_at' => $now,
                    'updated_at' => $now,
                ]);

            $approvedCount = DB::table('operations_stocktake_session_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_id', $sessionId)
                ->whereNotNull('approved_at')
                ->count();
            $sessionRevision = (int) $session->revision + 1;
            DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->update([
                    'approved_count' => $approvedCount,
                    'revision' => $sessionRevision,
                    'updated_at' => $now,
                ]);

            $this->recordStagedStocktakeEvent($sessionId, (int) $tenant->getKey(), (int) $workspace->getKey(), $actor, $sessionRevision, 'item_approved', [
                'item_id' => $itemId,
                'final_quantity' => $finalQuantity,
                'note' => $note,
                'lot_number' => $traceability['lot_number'],
                'serial_numbers' => $traceability['serial_numbers'],
                'expires_on' => $traceability['expires_on'],
                'traceability_scans' => $traceability['scans'],
                'variance_difference' => $variance['difference'],
                'variance_percentage' => $variance['percentage'],
                'variance_threshold_percentage' => $session->variance_threshold_percentage === null ? null : (string) $session->variance_threshold_percentage,
                'variance_exceeded' => $variance['exceeded'],
                'request_hash' => $payloadHash,
            ], $idempotencyKey);
        });
    }

    /**
     * Apply approved stocktake deltas only when the live stock still equals the
     * start-of-session snapshot. The operation is one transaction for the whole
     * warehouse so no partial reconciliation is possible.
     */
    public function completeStagedStocktake(int $workspaceId, int $sessionId, User $actor): void
    {
        DB::transaction(function () use ($workspaceId, $sessionId, $actor): void {
            $tenant = $this->currentTenant->require();
            $preSession = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $sessionId)
                ->first(['warehouse_id']);

            abort_unless($preSession, 404);
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [(int) $preSession->warehouse_id], requireActive: false) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);

            $session = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            if (! $session || $session->status !== 'review') {
                throw ValidationException::withMessages(['session' => 'این جلسه در مرحله بازبینی قابل نهایی‌سازی نیست.']);
            }
            if ((int) $session->approved_count !== (int) $session->item_count) {
                throw ValidationException::withMessages(['session' => 'همه اقلام باید توسط مدیر بازبینی و تأیید شوند.']);
            }

            $items = DB::table('operations_stocktake_session_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_id', $sessionId)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            $approvedEvents = DB::table('operations_stocktake_session_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_id', $sessionId)
                ->where('event_type', 'item_approved')
                ->get(['payload']);
            $traceabilityByItem = [];
            foreach ($approvedEvents as $approvedEvent) {
                $payload = is_string($approvedEvent->payload)
                    ? (json_decode($approvedEvent->payload, true) ?: [])
                    : ($approvedEvent->payload ?? []);
                if (isset($payload['item_id'])) {
                    $traceabilityByItem[(int) $payload['item_id']] = [
                        'scans' => is_array($payload['traceability_scans'] ?? null)
                            ? $payload['traceability_scans']
                            : [],
                    ];
                }
            }

            $productIds = $items->pluck('product_id')->map(static fn ($id): int => (int) $id)->all();
            $products = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages(['items' => 'فهرست کالاهای این جلسه دیگر کامل نیست.']);
            }

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $session->warehouse_id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $warehouse) {
                throw ValidationException::withMessages(['warehouse_id' => 'انبار در زمان نهایی‌سازی فعال نیست.']);
            }

            $balances = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $warehouse->id)
                ->whereIn('product_id', $productIds)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get(['product_id', 'quantity', 'average_unit_cost', 'valuation_currency', 'updated_at'])
                ->keyBy('product_id');

            $lastMovementIds = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $warehouse->id)
                ->whereIn('product_id', $productIds)
                ->groupBy('product_id')
                ->selectRaw('product_id, MAX(id) AS last_movement_id')
                ->pluck('last_movement_id', 'product_id')
                ->map(static fn ($id): int => (int) $id);

            $traceabilityPlans = [];
            foreach ($items as $item) {
                $product = $products->get($item->product_id);
                if ($product->status !== 'active' || $product->type !== 'product' || ! $product->track_inventory) {
                    throw ValidationException::withMessages([
                        'items' => 'یکی از کالاها پس از شروع شمارش غیرفعال شده است؛ جلسه را لغو و پس از بررسی دوباره شمارش کنید.',
                    ]);
                }

                $balance = $balances->get($item->product_id);
                $currentQuantity = (string) ($balance->quantity ?? '0.0000');
                $snapshotTimestamp = $item->system_balance_updated_at === null ? null : (string) $item->system_balance_updated_at;
                $currentTimestamp = $balance?->updated_at === null ? null : (string) $balance->updated_at;
                $snapshotMovementId = $item->system_last_movement_id_snapshot === null
                    ? null
                    : (int) $item->system_last_movement_id_snapshot;
                $currentMovementId = $lastMovementIds->get((int) $item->product_id);
                if ($balance === null
                    || Decimal::compare($currentQuantity, (string) $item->system_quantity_snapshot) !== 0
                    || $snapshotTimestamp !== $currentTimestamp
                    || $snapshotMovementId !== $currentMovementId) {
                    throw ValidationException::withMessages([
                        'session' => 'موجودی یکی از کالاها در زمان شمارش تغییر کرده است؛ برای جلوگیری از تعدیل اشتباه، این جلسه قابل نهایی‌سازی نیست. جلسه را لغو و شمارش تازه‌ای آغاز کنید.',
                    ]);
                }

                if (! array_key_exists((int) $item->id, $traceabilityByItem)) {
                    throw ValidationException::withMessages(['items' => 'اطلاعات تأیید شناسه رهگیری یکی از اقلام در تاریخچه جلسه پیدا نشد.']);
                }

                $scans = $traceabilityByItem[(int) $item->id]['scans'];
                if ($scans === [] && $this->inventoryTraceability->hasProductTraceabilityHistory(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $product->id,
                )) {
                    throw ValidationException::withMessages([
                        'items' => 'این کالا سابقه رهگیری بچ یا سریال دارد؛ تمام شناسه‌های موجودی نهایی باید اسکن شوند.',
                    ]);
                }

                $traceabilityPlans[(int) $item->id] = $this->inventoryTraceability->prepareStocktakeCounts(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $product->id,
                    (int) $warehouse->id,
                    $actor,
                    $currentQuantity,
                    (string) $item->final_quantity,
                    $scans,
                );
            }

            $stocktakeIdempotencyKey = hash('sha256', 'staged-stocktake:'.$sessionId);
            $stocktakePayload = [
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'session_id' => $sessionId,
                'warehouse_id' => (int) $warehouse->id,
                'reason' => (string) $session->reason,
                'items' => $items->map(static fn ($item): array => [
                    'item_id' => (int) $item->id,
                    'product_id' => (int) $item->product_id,
                    'system_quantity' => (string) $item->system_quantity_snapshot,
                    'counted_quantity' => (string) $item->final_quantity,
                    'scans' => $traceabilityByItem[(int) $item->id]['scans'],
                ])->all(),
            ];
            $stocktakePayloadHash = hash('sha256', json_encode(
                $stocktakePayload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));
            $existingStocktake = DB::table('operations_stocktakes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $stocktakeIdempotencyKey)
                ->lockForUpdate()
                ->first(['id', 'payload_hash']);
            if ($existingStocktake && ! hash_equals((string) $existingStocktake->payload_hash, $stocktakePayloadHash)) {
                throw ValidationException::withMessages(['session' => 'این جلسه قبلاً با داده‌های متفاوت به موجودی‌گیری رسمی تبدیل شده است.']);
            }

            $now = now();
            $stocktakeId = $existingStocktake
                ? (int) $existingStocktake->id
                : (int) DB::table('operations_stocktakes')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'warehouse_id' => $warehouse->id,
                    'reason' => (string) $session->reason,
                    'idempotency_key' => $stocktakeIdempotencyKey,
                    'payload_hash' => $stocktakePayloadHash,
                    'created_by' => $actor->getKey(),
                    'recorded_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

            $stocktakeItemIds = [];
            foreach ($items as $item) {
                $existingItem = DB::table('operations_stocktake_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('stocktake_id', $stocktakeId)
                    ->where('product_id', $item->product_id)
                    ->first(['id']);
                $stocktakeItemIds[(int) $item->id] = $existingItem
                    ? (int) $existingItem->id
                    : (int) DB::table('operations_stocktake_items')->insertGetId([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'stocktake_id' => $stocktakeId,
                        'product_id' => $item->product_id,
                        'system_quantity' => (string) $item->system_quantity_snapshot,
                        'counted_quantity' => (string) $item->final_quantity,
                        'difference_quantity' => Decimal::add(
                            (string) $item->final_quantity,
                            '-'.(string) $item->system_quantity_snapshot,
                        ),
                        'note' => (string) $item->final_note,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
            }

            $adjustedCount = 0;
            $traceabilityInitializedCount = 0;
            foreach ($items as $item) {
                $product = $products->get($item->product_id);
                $balance = $balances->get($item->product_id);
                $currentQuantity = (string) ($balance->quantity ?? '0.0000');
                $difference = Decimal::add((string) $item->final_quantity, '-'.$currentQuantity);
                $traceabilityPlan = $traceabilityPlans[(int) $item->id];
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
                    $openingKey = hash('sha256', 'staged-stocktake:'.$sessionId.':'.$product->id.':traceability-opening');
                    $this->applyStock(
                        $tenant->getKey(),
                        $workspace->getKey(),
                        (int) $product->id,
                        (int) $warehouse->id,
                        $currentQuantity,
                        $openingKey,
                        $actor->getKey(),
                        'stocktake_adjustment',
                        'stocktake_traceability_opening',
                        $stocktakeId,
                        (string) $session->reason,
                        $openingUnitCost,
                        $openingCurrency,
                        $currentQuantity,
                        $product->unit_id === null ? null : (int) $product->unit_id,
                        '1.0000000000',
                        allowTraceabilityInflow: true,
                    );

                    $openingMovementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('idempotency_key', $openingKey)
                        ->value('id');
                    if ($openingMovementId < 1) {
                        throw ValidationException::withMessages(['items' => 'گردش افتتاحیه ردیابی موجودی پیدا نشد.']);
                    }

                    $this->inventoryTraceability->attachStocktakeOpeningMovement(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $product->id,
                        $openingMovementId,
                        $stocktakeId,
                        $actor,
                        $traceabilityByItem[(int) $item->id]['scans'],
                    );

                    $offsetKey = hash('sha256', 'staged-stocktake:'.$sessionId.':'.$product->id.':traceability-offset');
                    $this->applyStock(
                        $tenant->getKey(),
                        $workspace->getKey(),
                        (int) $product->id,
                        (int) $warehouse->id,
                        '-'.$currentQuantity,
                        $offsetKey,
                        $actor->getKey(),
                        'stocktake_adjustment',
                        'stocktake_traceability_offset',
                        $stocktakeId,
                        (string) $session->reason,
                        allowTraceabilityReconciliation: true,
                    );

                    $offsetMovementId = (int) DB::table('operations_inventory_movements')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('idempotency_key', $offsetKey)
                        ->value('id');
                    if ($offsetMovementId < 1) {
                        throw ValidationException::withMessages(['items' => 'گردش جبرانی افتتاحیه ردیابی موجودی پیدا نشد.']);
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
                        ? hash('sha256', 'staged-stocktake:'.$sessionId.':'.$product->id)
                        : hash('sha256', 'staged-stocktake:'.$sessionId.':'.$product->id.':trace:'.$unitId);
                    $isAddition = Decimal::compare($delta, '0') > 0;

                    $this->applyStock(
                        $tenant->getKey(),
                        $workspace->getKey(),
                        (int) $product->id,
                        (int) $warehouse->id,
                        $delta,
                        $movementKey,
                        $actor->getKey(),
                        'stocktake_adjustment',
                        'stocktake',
                        $stocktakeId,
                        (string) $session->reason,
                        $isAddition && $balance->average_unit_cost !== null
                            ? (string) $balance->average_unit_cost
                            : null,
                        $isAddition && $balance->valuation_currency !== null
                            ? (string) $balance->valuation_currency
                            : null,
                        $delta,
                        $product->unit_id === null ? null : (int) $product->unit_id,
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
                            throw ValidationException::withMessages(['items' => 'گردش اصلاحی بچ یا سریال برای موجودی‌گیری پیدا نشد.']);
                        }
                        $movementIds[$unitId] = $movementId;
                    }
                    $adjustedCount++;
                }

                if (($traceabilityPlan['tracked'] ?? false) === true) {
                    $this->inventoryTraceability->recordStocktakeSnapshot(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $product->id,
                        $stocktakeId,
                        $stocktakeItemIds[(int) $item->id],
                        $actor,
                        $traceabilityPlan,
                        $movementIds,
                    );
                }
            }

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'operations.inventory.stocktake_recorded', 'operations_stocktake', $stocktakeId, [
                'branch_ids' => $branchIds,
                'item_count' => $items->count(),
                'adjusted_count' => $adjustedCount,
                'traceability_initialized_count' => $traceabilityInitializedCount,
                'source' => 'staged_session',
            ]);

            $revision = (int) $session->revision + 1;
            DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->update([
                    'status' => 'completed',
                    'completed_by' => $actor->getKey(),
                    'completed_at' => $now,
                    'revision' => $revision,
                    'updated_at' => $now,
                ]);

            $this->recordStagedStocktakeEvent($sessionId, (int) $tenant->getKey(), (int) $workspace->getKey(), $actor, $revision, 'completed', [
                'item_count' => (int) $session->item_count,
                'approved_count' => (int) $session->approved_count,
                'stocktake_id' => $stocktakeId,
            ]);
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'operations.inventory.staged_stocktake_completed', 'operations_stocktake_session', $sessionId, [
                'branch_ids' => $branchIds,
                'warehouse_id' => (int) $warehouse->id,
                'item_count' => (int) $session->item_count,
                'stocktake_id' => $stocktakeId,
            ]);
        });
    }
    public function cancelStagedStocktake(int $workspaceId, int $sessionId, User $actor, string $reason): void
    {
        DB::transaction(function () use ($workspaceId, $sessionId, $actor, $reason): void {
            $tenant = $this->currentTenant->require();
            $preSession = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $sessionId)
                ->first(['warehouse_id']);

            abort_unless($preSession, 404);
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [(int) $preSession->warehouse_id], requireActive: false) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $session = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            if (! $session || ! in_array($session->status, ['counting', 'review'], true)) {
                throw ValidationException::withMessages(['session' => 'این جلسه در وضعیت قابل لغو نیست.']);
            }

            $reason = trim($reason);
            if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => 'علت لغو باید بین ۳ تا ۵۰۰ نویسه باشد.']);
            }

            $revision = (int) $session->revision + 1;
            $now = now();
            DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->update([
                    'status' => 'cancelled',
                    'cancelled_at' => $now,
                    'cancellation_reason' => $reason,
                    'revision' => $revision,
                    'updated_at' => $now,
                ]);

            $this->recordStagedStocktakeEvent($sessionId, (int) $tenant->getKey(), (int) $workspace->getKey(), $actor, $revision, 'cancelled', ['reason' => $reason]);
        });
    }

    /**
     * Compare final/observed quantity to the immutable opening balance without
     * floating-point arithmetic. A non-zero result against a zero baseline is
     * over every configured threshold.
     *
     * @return array{difference: string, percentage: ?string, exceeded: bool}
     */

    /**
     * @param array<string,mixed> $input
     * @return array{lot_number:?string,serial_numbers:array<int,string>,expires_on:?string}
     */
    private function normalizeStocktakeTraceability(
        int $tenantId,
        int $workspaceId,
        object $product,
        string $systemQuantity,
        string $finalQuantity,
        array $input,
    ): array {
        $mode = (string) ($product->tracking_mode ?? 'none');
        $lotNumber = filled($input['lot_number'] ?? null) ? trim((string) $input['lot_number']) : null;
        $expiresOn = filled($input['expires_on'] ?? null) ? trim((string) $input['expires_on']) : null;
        $serialInput = $input['serial_numbers'] ?? [];
        $directScans = $input['traceability_scans'] ?? null;

        if (! is_array($serialInput)) {
            throw ValidationException::withMessages(['serial_numbers' => 'فهرست شماره‌سریال‌ها معتبر نیست.']);
        }
        if ($directScans !== null && ! is_array($directScans)) {
            throw ValidationException::withMessages(['traceability_scans' => 'فهرست اسکن‌های GS1 معتبر نیست.']);
        }

        $serialNumbers = [];
        foreach ($serialInput as $serial) {
            $value = trim((string) $serial);
            if ($value === '' || mb_strlen($value) > 20 || in_array($value, $serialNumbers, true)) {
                throw ValidationException::withMessages([
                    'serial_numbers' => 'شماره‌سریال‌ها باید غیرخالی، یکتا و حداکثر ۲۰ نویسه باشند.',
                ]);
            }
            $serialNumbers[] = $value;
        }
        sort($serialNumbers, SORT_STRING);

        if (! in_array($mode, ['none', 'lot', 'serial'], true)) {
            throw ValidationException::withMessages(['tracking_mode' => 'روش رهگیری کالا معتبر نیست.']);
        }

        $finalQuantity = Decimal::add($finalQuantity, '0');
        if (Decimal::compare($finalQuantity, '0') < 0) {
            throw ValidationException::withMessages(['final_quantity' => 'مقدار نهایی نمی‌تواند منفی باشد.']);
        }

        $hasDirectScans = is_array($directScans) && $directScans !== [];
        $hasLegacyInput = $lotNumber !== null || $serialNumbers !== [] || $expiresOn !== null;

        if ($mode === 'none') {
            if ($hasLegacyInput || $hasDirectScans) {
                throw ValidationException::withMessages([
                    'tracking_mode' => 'برای کالای بدون رهگیری نباید شناسه بچ، سریال یا اسکن ثبت شود.',
                ]);
            }

            return [
                'lot_number' => null,
                'serial_numbers' => [],
                'expires_on' => null,
                'scans' => [],
            ];
        }

        if ($hasDirectScans && $hasLegacyInput) {
            throw ValidationException::withMessages([
                'traceability_scans' => 'اسکن مستقیم GS1 را با فیلدهای دستی بچ یا سریال هم‌زمان ارسال نکنید.',
            ]);
        }

        $scans = [];
        if ($hasDirectScans) {
            if (count($directScans) > 100) {
                throw ValidationException::withMessages(['traceability_scans' => 'برای هر قلم حداکثر ۱۰۰ اسکن ردیابی مجاز است.']);
            }

            $total = '0.0000';
            $scanKinds = [];
            foreach ($directScans as $scan) {
                if (! is_array($scan)
                    || ! is_string($scan['raw_value'] ?? null)
                    || ! is_scalar($scan['quantity'] ?? null)
                    || (isset($scan['format']) && ! is_string($scan['format']))) {
                    throw ValidationException::withMessages(['traceability_scans' => 'ساختار اسکن GS1 معتبر نیست.']);
                }

                try {
                    $rawValue = BarcodeValue::assertValid(
                        trim($scan['raw_value']),
                        isset($scan['format']) ? trim($scan['format']) : null,
                    );
                    $attributes = BarcodeValue::parseGs1($rawValue);
                    $quantity = Decimal::add(trim((string) $scan['quantity']), '0');
                } catch (ValidationException|\InvalidArgumentException) {
                    throw ValidationException::withMessages(['traceability_scans' => 'مقدار یا ساختار اسکن GS1 معتبر نیست.']);
                }

                $kind = isset($attributes['21']) ? 'serial' : (isset($attributes['10']) ? 'lot' : 'invalid');
                if ($kind !== $mode) {
                    throw ValidationException::withMessages([
                        $mode === 'lot' ? 'lot_number' : 'serial_numbers' => 'نوع شناسه GS1 با روش رهگیری کالا سازگار نیست.',
                    ]);
                }
                if (Decimal::compare($quantity, '0') <= 0
                    || ($kind === 'serial' && Decimal::compare($quantity, '1.0000') !== 0)) {
                    throw ValidationException::withMessages(['traceability_scans' => 'مقدار اسکن سریال باید دقیقاً یک و مقدار اسکن بچ باید مثبت باشد.']);
                }

                $scanKinds[$kind] = true;
                $scans[] = [
                    'raw_value' => $rawValue,
                    'quantity' => $quantity,
                    ...((isset($scan['format']) && $scan['format'] !== '') ? ['format' => $scan['format']] : []),
                ];
                $total = Decimal::add($total, $quantity);
            }

            if (count($scanKinds) !== 1 || Decimal::compare($total, $finalQuantity) !== 0) {
                throw ValidationException::withMessages([
                    'traceability_scans' => 'جمع مقدار اسکن‌های بچ یا سریال باید دقیقاً با مقدار نهایی شمارش برابر باشد.',
                ]);
            }
            if ($mode === 'serial' && Decimal::compare($finalQuantity, (string) ((int) $finalQuantity)) !== 0) {
                throw ValidationException::withMessages(['serial_numbers' => 'مقدار نهایی کالای سریالی باید عدد صحیح باشد.']);
            }
        } elseif ($mode === 'lot') {
            if ($serialNumbers !== []) {
                throw ValidationException::withMessages(['serial_numbers' => 'این کالا با شماره بچ رهگیری می‌شود.']);
            }
            if (Decimal::compare($finalQuantity, '0') > 0) {
                if ($lotNumber === null || $lotNumber === '' || mb_strlen($lotNumber) > 20) {
                    throw ValidationException::withMessages([
                        'lot_number' => 'برای موجودی نهایی کالای بچ‌محور، شماره بچ الزامی است.',
                    ]);
                }
                $scans[] = [
                    'raw_value' => $this->stagedStocktakeGs1Value(
                        $tenantId,
                        $workspaceId,
                        $product,
                        'lot',
                        $lotNumber,
                        $expiresOn,
                    ),
                    'quantity' => $finalQuantity,
                ];
            }
        } else {
            if ($lotNumber !== null || $expiresOn !== null) {
                throw ValidationException::withMessages(['lot_number' => 'این کالا با شماره‌سریال رهگیری می‌شود.']);
            }
            if (Decimal::compare($finalQuantity, (string) ((int) $finalQuantity)) !== 0
                || count($serialNumbers) !== (int) $finalQuantity) {
                throw ValidationException::withMessages([
                    'serial_numbers' => 'تعداد شماره‌سریال‌ها باید دقیقاً برابر تعداد صحیح واحدهای موجودی نهایی باشد.',
                ]);
            }
            foreach ($serialNumbers as $serial) {
                $scans[] = [
                    'raw_value' => $this->stagedStocktakeGs1Value(
                        $tenantId,
                        $workspaceId,
                        $product,
                        'serial',
                        $serial,
                        null,
                    ),
                    'quantity' => '1.0000',
                ];
            }
        }

        return [
            'lot_number' => $lotNumber,
            'serial_numbers' => $serialNumbers,
            'expires_on' => $expiresOn,
            'scans' => $scans,
        ];
    }

    private function stagedStocktakeGs1Value(
        int $tenantId,
        int $workspaceId,
        object $product,
        string $kind,
        string $identifier,
        ?string $expiresOn,
    ): string {
        $barcode = BarcodeValue::normalize(trim((string) ($product->barcode ?? '')));
        if (preg_match('/^\d{13}$/D', $barcode) === 1) {
            $gtin = '0'.$barcode;
        } elseif (preg_match('/^\d{14}$/D', $barcode) === 1) {
            $gtin = $barcode;
        } else {
            throw ValidationException::withMessages([
                'barcode' => 'برای تبدیل شناسه دستی به GS1، بارکد GTIN-13 یا GTIN-14 معتبر کالا لازم است.',
            ]);
        }
        if (! BarcodeValue::hasValidMod10CheckDigit($gtin)) {
            throw ValidationException::withMessages(['barcode' => 'رقم کنترل GTIN کالا معتبر نیست.']);
        }

        $unit = DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', (int) $product->id)
            ->where('kind', $kind)
            ->where('identifier_hash', hash('sha256', $identifier))
            ->lockForUpdate()
            ->first([
                'identifier',
                'lot_code',
                'expiry_ai',
                'production_ai',
                'packaging_ai',
                'best_before_ai',
                'sell_by_ai',
            ]);

        if ($unit && (string) $unit->identifier !== $identifier) {
            throw ValidationException::withMessages(['items' => 'شناسه ردیابی با یک شناسه تاریخی دیگر برخورد کرده است.']);
        }

        $requestedExpiryAi = null;
        if ($expiresOn !== null) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiresOn);
            if (! $date || $date->format('Y-m-d') !== $expiresOn) {
                throw ValidationException::withMessages(['expires_on' => 'تاریخ انقضا باید معتبر و به شکل YYYY-MM-DD باشد.']);
            }
            $requestedExpiryAi = $date->format('ymd');
        }

        $expiryAi = $unit?->expiry_ai === null ? $requestedExpiryAi : (string) $unit->expiry_ai;
        if ($unit && $requestedExpiryAi !== null && $requestedExpiryAi !== $expiryAi) {
            throw ValidationException::withMessages(['expires_on' => 'تاریخ انقضای شناسه تاریخی قابل تغییر نیست.']);
        }
        if (! $unit && $kind === 'lot' && (bool) ($product->requires_expiry_date ?? false) && $expiryAi === null) {
            throw ValidationException::withMessages(['expires_on' => 'برای ثبت بچ جدید این کالا، تاریخ انقضا الزامی است.']);
        }

        $rawValue = '(01)'.$gtin;
        if ($kind === 'lot') {
            $lotCode = $unit?->lot_code !== null ? (string) $unit->lot_code : $identifier;
            $rawValue .= '(10)'.$lotCode;
        } else {
            $rawValue .= '(21)'.$identifier;
        }

        foreach ([
            '17' => $expiryAi,
            '11' => $unit?->production_ai,
            '13' => $unit?->packaging_ai,
            '15' => $unit?->best_before_ai,
            '16' => $unit?->sell_by_ai,
        ] as $ai => $value) {
            if ($value !== null && (string) $value !== '') {
                $rawValue .= '('.$ai.')'.(string) $value;
            }
        }

        return $rawValue;
    }
    private function stagedStocktakeVariance(string $systemQuantity, string $countedQuantity, ?string $threshold): array
    {
        $difference = Decimal::compare($systemQuantity, $countedQuantity) >= 0
            ? Decimal::subtract($systemQuantity, $countedQuantity)
            : Decimal::subtract($countedQuantity, $systemQuantity);
        $baseline = Decimal::compare($systemQuantity, '0') < 0
            ? Decimal::subtract('0', $systemQuantity)
            : Decimal::add($systemQuantity, '0');
        $percentage = Decimal::compare($baseline, '0') === 0
            ? (Decimal::compare($difference, '0') === 0 ? '0.0000' : null)
            : Decimal::multiplyDivide($difference, '100', $baseline);
        $exceeded = $threshold !== null && (
            Decimal::compare($baseline, '0') === 0
                ? Decimal::compare($difference, '0') > 0
                : Decimal::compare((string) $percentage, $threshold) > 0
        );

        return [
            'difference' => $difference,
            'percentage' => $percentage,
            'exceeded' => $exceeded,
        ];
    }

    private function recordStagedStocktakeEvent(
        int $sessionId,
        int $tenantId,
        int $workspaceId,
        User $actor,
        int $revision,
        string $eventType,
        array $payload,
        ?string $idempotencyKey = null,
    ): void {
        DB::table('operations_stocktake_session_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'session_id' => $sessionId,
            'revision' => $revision,
            'event_type' => $eventType,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'idempotency_key' => $idempotencyKey ?? hash('sha256', implode('|', [
                'staged-stocktake-event',
                $tenantId,
                $workspaceId,
                $sessionId,
                $revision,
                $eventType,
            ])),
            'actor_id' => $actor->getKey(),
            'created_at' => now(),
        ]);
    }

    /**
     * Build a blind CSV/XLSX template containing only the uncounted items for
     * the active round. System balances and previous counts are never exported.
     *
     * @return array{session:array<string,int|string>,items:array<int,array<string,int|string|null>>}
     */
    public function stagedStocktakeTemplateData(int $workspaceId, int $sessionId, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $preSession = DB::table('operations_stocktake_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('id', $sessionId)
            ->first(['warehouse_id']);

        abort_unless($preSession, 404);
        $branchIds = $this->branchIdsForWarehouses($workspaceId, [(int) $preSession->warehouse_id], requireActive: true) ?? [];
        [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);

        $session = DB::table('operations_stocktake_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $sessionId)
            ->first(['id', 'warehouse_id', 'active_round', 'status']);

        if (! $session || $session->status !== 'counting') {
            throw ValidationException::withMessages(['session' => 'قالب فقط برای جلسه‌ای که در حال شمارش است ساخته می‌شود.']);
        }

        $items = DB::table('operations_stocktake_session_items as items')
            ->where('items.tenant_id', $tenant->getKey())
            ->where('items.workspace_id', $workspace->getKey())
            ->where('items.session_id', $sessionId)
            ->whereNotExists(function ($query) use ($tenant, $workspace, $session): void {
                $query->selectRaw('1')
                    ->from('operations_stocktake_session_counts as counts')
                    ->whereColumn('counts.tenant_id', 'items.tenant_id')
                    ->whereColumn('counts.workspace_id', 'items.workspace_id')
                    ->whereColumn('counts.session_id', 'items.session_id')
                    ->whereColumn('counts.session_item_id', 'items.id')
                    ->where('counts.tenant_id', $tenant->getKey())
                    ->where('counts.workspace_id', $workspace->getKey())
                    ->where('counts.session_id', $session->id)
                    ->where('counts.round_number', (int) $session->active_round);
            })
            ->orderBy('items.product_name_snapshot')
            ->orderBy('items.product_id')
            ->limit(5001)
            ->get([
                'items.product_id',
                'items.sku_snapshot',
                'items.product_name_snapshot',
                'items.unit_name_snapshot',
                'items.unit_symbol_snapshot',
            ]);

        if ($items->count() > 5000) {
            throw ValidationException::withMessages(['file' => 'تعداد اقلام قالب بیش از سقف ۵۰۰۰ ردیف است.']);
        }

        return [
            'session' => [
                'id' => (int) $session->id,
                'activeRound' => (int) $session->active_round,
                'warehouseId' => (int) $session->warehouse_id,
            ],
            'items' => $items->map(static fn ($item): array => [
                'productId' => (int) $item->product_id,
                'sku' => $item->sku_snapshot === null ? '' : (string) $item->sku_snapshot,
                'productName' => (string) $item->product_name_snapshot,
                'unitName' => $item->unit_name_snapshot === null ? '' : (string) $item->unit_name_snapshot,
                'unitSymbol' => $item->unit_symbol_snapshot === null ? '' : (string) $item->unit_symbol_snapshot,
            ])->values()->all(),
        ];
    }

    /**
     * Atomically import every uncounted item in the active blind-count round.
     * The supplied file contains base-unit quantities only; system/prior-round
     * values are never needed or read by the importer.
     */
    public function importStagedStocktakeCounts(
        int $workspaceId,
        int $sessionId,
        User $actor,
        string $filePath,
        string $format,
        string $clientKey,
        bool $previewOnly = false,
    ): int|array {
        if (! in_array($format, ['csv', 'xlsx'], true) || ! is_file($filePath) || ! is_readable($filePath)) {
            throw ValidationException::withMessages(['file' => 'فایل شمارش قابل خواندن نیست یا قالب آن پشتیبانی نمی‌شود.']);
        }
        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $clientKey) !== 1) {
            throw ValidationException::withMessages(['idempotency_key' => 'کلید تکرار درخواست معتبر نیست.']);
        }

        $fileHash = hash_file('sha256', $filePath);
        if (! is_string($fileHash)) {
            throw ValidationException::withMessages(['file' => 'اثر انگشت فایل محاسبه نشد.']);
        }

        $reader = app(\App\Services\DataExchange\SpreadsheetReader::class);
        $generator = $reader->rows($filePath, $format);
        $headers = $generator->current();

        if (! is_array($headers) || $headers === []) {
            throw ValidationException::withMessages(['file' => 'سطر عنوان ستون‌ها در فایل پیدا نشد.']);
        }

        $headers = array_map(static fn ($value): string => mb_strtolower(trim((string) $value)), $headers);
        if (count(array_filter($headers, static fn (string $header): bool => $header !== '')) !== count($headers)
            || count(array_unique($headers)) !== count($headers)) {
            throw ValidationException::withMessages(['file' => 'نام تمام ستون‌ها باید پر و یکتا باشد.']);
        }

        $allowedHeaders = ['product_id', 'round_number', 'sku', 'product_name', 'unit_name', 'unit_symbol', 'counted_quantity', 'note'];
        $requiredHeaders = ['product_id', 'round_number', 'sku', 'product_name', 'unit_name', 'unit_symbol', 'counted_quantity'];
        if (
            array_diff($headers, $allowedHeaders) !== []
            || array_diff($requiredHeaders, $headers) !== []
        ) {
            throw ValidationException::withMessages([
                'file' => 'ستون‌های لازم product_id و counted_quantity هستند؛ ستون‌های اضافی پشتیبانی نمی‌شوند.',
            ]);
        }

        $headerIndex = array_flip($headers);
        $rowsByProduct = [];
        $rowNumber = 1;
        $generator->next();

        while ($generator->valid()) {
            $rowNumber++;
            $cells = $generator->current();
            if (! is_array($cells)) {
                throw ValidationException::withMessages(['file' => 'ساختار ردیف '.$rowNumber.' معتبر نیست.']);
            }

            $hasValue = false;
            foreach ($cells as $cell) {
                if (trim((string) $cell) !== '') {
                    $hasValue = true;
                    break;
                }
            }
            if (! $hasValue) {
                $generator->next();
                continue;
            }

            foreach (array_slice($cells, count($headers)) as $extraCell) {
                if (trim((string) $extraCell) !== '') {
                    throw ValidationException::withMessages([
                        'file' => 'ردیف '.$rowNumber.' دارای داده در ستونی است که در سرستون تعریف نشده است.',
                    ]);
                }
            }

            if (count($rowsByProduct) >= 5000) {
                throw ValidationException::withMessages(['file' => 'فایل شمارش حداکثر می‌تواند ۵۰۰۰ قلم داشته باشد.']);
            }

            $value = static fn (string $key): string => isset($headerIndex[$key])
                ? trim((string) ($cells[$headerIndex[$key]] ?? ''))
                : '';
            $roundNumber = filter_var($value('round_number'), FILTER_VALIDATE_INT);
            if ($roundNumber === false || $roundNumber < 1) {
                throw ValidationException::withMessages(['file' => 'شماره دور در ردیف '.$rowNumber.' معتبر نیست.']);
            }

            $productId = filter_var($value('product_id'), FILTER_VALIDATE_INT);
            if ($productId === false || $productId < 1) {
                throw ValidationException::withMessages(['file' => 'شناسه کالا در ردیف '.$rowNumber.' معتبر نیست.']);
            }
            if (array_key_exists($productId, $rowsByProduct)) {
                throw ValidationException::withMessages(['file' => 'شناسه کالا در ردیف '.$rowNumber.' تکراری است.']);
            }

            try {
                $quantity = Decimal::add($value('counted_quantity'), '0');
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['file' => 'مقدار شمارش در ردیف '.$rowNumber.' معتبر نیست.']);
            }
            if (Decimal::compare($quantity, '0') < 0) {
                throw ValidationException::withMessages(['file' => 'مقدار شمارش در ردیف '.$rowNumber.' نمی‌تواند منفی باشد.']);
            }

            $note = $value('note');
            if (mb_strlen($note) > 255) {
                throw ValidationException::withMessages(['file' => 'یادداشت ردیف '.$rowNumber.' بیش از ۲۵۵ نویسه است.']);
            }

            $rowsByProduct[(int) $productId] = [
                'product_id' => (int) $productId,
                'round_number' => (int) $roundNumber,
                'sku' => $value('sku'),
                'product_name' => $value('product_name'),
                'unit_name' => $value('unit_name'),
                'unit_symbol' => $value('unit_symbol'),
                'quantity' => $quantity,
                'note' => $note === '' ? null : $note,
                'row_number' => $rowNumber,
            ];
            $generator->next();
        }

        if ($rowsByProduct === []) {
            throw ValidationException::withMessages(['file' => 'فایل هیچ ردیف شمارش معتبری ندارد.']);
        }

        $requestHash = hash('sha256', json_encode([
            'session_id' => $sessionId,
            'format' => $format,
            'file_hash' => $fileHash,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return DB::transaction(function () use ($workspaceId, $sessionId, $actor, $clientKey, $rowsByProduct, $fileHash, $requestHash, $previewOnly): int|array {
            $tenant = $this->currentTenant->require();
            $preSession = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $sessionId)
                ->first(['warehouse_id']);

            abort_unless($preSession, 404);
            $branchIds = $this->branchIdsForWarehouses($workspaceId, [(int) $preSession->warehouse_id], requireActive: true) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);

            $session = DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            abort_unless($session, 404);
            $batchKey = hash('sha256', implode('|', [
                $tenant->getKey(),
                $workspace->getKey(),
                $sessionId,
                'counts-import',
                $clientKey,
            ]));
            $eventKey = hash('sha256', 'staged-stocktake-import:'.$batchKey);
            $existingEvent = DB::table('operations_stocktake_session_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $eventKey)
                ->first();

            if ($existingEvent) {
                $payload = is_string($existingEvent->payload)
                    ? (json_decode($existingEvent->payload, true) ?: [])
                    : ($existingEvent->payload ?? []);
                if (! hash_equals((string) ($payload['request_hash'] ?? ''), $requestHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای فایل دیگری استفاده شده است.',
                    ]);
                }

                $importedCount = (int) ($payload['count'] ?? 0);

                return $previewOnly
                    ? [
                        'roundNumber' => (int) ($payload['round_number'] ?? $session->active_round),
                        'count' => $importedCount,
                        'items' => [],
                        'truncated' => false,
                        'alreadyImported' => true,
                    ]
                    : $importedCount;
            }

            if ($session->status !== 'counting') {
                throw ValidationException::withMessages(['session' => 'فقط جلسه در حال شمارش فایل دریافت می‌کند.']);
            }

            $pendingItems = DB::table('operations_stocktake_session_items as items')
                ->where('items.tenant_id', $tenant->getKey())
                ->where('items.workspace_id', $workspace->getKey())
                ->where('items.session_id', $sessionId)
                ->whereNotExists(function ($query) use ($tenant, $workspace, $sessionId, $session): void {
                    $query->selectRaw('1')
                        ->from('operations_stocktake_session_counts as counts')
                        ->whereColumn('counts.tenant_id', 'items.tenant_id')
                        ->whereColumn('counts.workspace_id', 'items.workspace_id')
                        ->whereColumn('counts.session_id', 'items.session_id')
                        ->whereColumn('counts.session_item_id', 'items.id')
                        ->where('counts.tenant_id', $tenant->getKey())
                        ->where('counts.workspace_id', $workspace->getKey())
                        ->where('counts.session_id', $sessionId)
                        ->where('counts.round_number', (int) $session->active_round);
                })
                ->orderBy('items.product_id')
                ->lockForUpdate()
                ->get([
                    'items.id',
                    'items.product_id',
                    'items.sku_snapshot',
                    'items.product_name_snapshot',
                    'items.unit_name_snapshot',
                    'items.unit_symbol_snapshot',
                ]);

            if ($pendingItems->count() !== count($rowsByProduct)) {
                throw ValidationException::withMessages([
                    'file' => 'فایل باید دقیقاً تمام کالاهای شمارش‌نشده دور فعال را داشته باشد؛ قالب تازه را دریافت کنید.',
                ]);
            }

            foreach ($rowsByProduct as $row) {
                if ($row['round_number'] !== (int) $session->active_round) {
                    throw ValidationException::withMessages([
                        'file' => 'فایل برای دور '.$row['round_number'].' ساخته شده است، اما دور فعال '.$session->active_round.' است؛ قالب تازه دریافت کنید.',
                    ]);
                }
            }

            $itemsByProduct = $pendingItems->keyBy('product_id');
            foreach ($rowsByProduct as $productId => $row) {
                $item = $itemsByProduct->get($productId);
                if (! $item) {
                    throw ValidationException::withMessages([
                        'file' => 'کالای ردیف '.$row['row_number'].' به اقلام باقی‌مانده دور فعال تعلق ندارد.',
                    ]);
                }

                $checks = [
                    'sku' => ['expected' => (string) ($item->sku_snapshot ?? ''), 'actual' => $row['sku']],
                    'product_name' => ['expected' => (string) $item->product_name_snapshot, 'actual' => $row['product_name']],
                    'unit_name' => ['expected' => (string) ($item->unit_name_snapshot ?? ''), 'actual' => $row['unit_name']],
                    'unit_symbol' => ['expected' => (string) ($item->unit_symbol_snapshot ?? ''), 'actual' => $row['unit_symbol']],
                ];

                foreach ($checks as $field => $check) {
                    $expected = $check['expected'];
                    if (preg_match('/^[\t\r\n ]*[=+\-@]/u', $expected) === 1) {
                        $expected = "'".$expected;
                    }
                    if ($check['actual'] !== $expected) {
                        throw ValidationException::withMessages([
                            'file' => 'اطلاعات شناسه کالا در ردیف '.$row['row_number'].' با snapshot جلسه مطابقت ندارد.',
                        ]);
                    }
                }
            }

            $productIds = $pendingItems->pluck('product_id')->map(static fn ($id): int => (int) $id)->all();
            $products = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $productIds)
                ->where('status', 'active')
                ->where('type', 'product')
                ->where('track_inventory', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages(['file' => 'یک یا چند کالا دیگر فعال یا قابل شمارش نیستند.']);
            }

            $now = now();
            $countRows = [];
            $previewItems = [];
            foreach ($pendingItems as $item) {
                $row = $rowsByProduct[(int) $item->product_id];
                $product = $products->get((int) $item->product_id);
                $conversion = app(MeasurementUnitConversionService::class)->toStockUnit(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $product,
                    $row['quantity'],
                    null,
                    'inventory',
                );
                $payloadHash = hash('sha256', json_encode([
                    'session_id' => $sessionId,
                    'item_id' => (int) $item->id,
                    'round_number' => (int) $session->active_round,
                    'counted_quantity' => $conversion['quantity'],
                    'note' => $row['note'],
                    'actor_id' => (int) $actor->getKey(),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

                $previewItems[] = [
                    'productId' => (int) $item->product_id,
                    'sku' => (string) ($item->sku_snapshot ?? ''),
                    'productName' => (string) $item->product_name_snapshot,
                    'unitName' => (string) ($item->unit_name_snapshot ?? ''),
                    'unitSymbol' => (string) ($item->unit_symbol_snapshot ?? ''),
                    'enteredQuantity' => $row['quantity'],
                    'stockQuantity' => $conversion['quantity'],
                    'note' => $row['note'],
                ];

                $countRows[] = [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'session_id' => $sessionId,
                    'session_item_id' => $item->id,
                    'round_number' => (int) $session->active_round,
                    'counted_quantity' => $conversion['quantity'],
                    'entered_quantity' => $row['quantity'],
                    'entered_unit_id' => $conversion['source_unit']->id,
                    'unit_conversion_factor' => $conversion['factor'],
                    'note' => $row['note'],
                    'idempotency_key' => hash('sha256', $batchKey.':'.(int) $item->product_id),
                    'payload_hash' => $payloadHash,
                    'counted_by' => $actor->getKey(),
                    'counted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($previewOnly) {
                return [
                    'roundNumber' => (int) $session->active_round,
                    'count' => count($countRows),
                    'items' => array_slice($previewItems, 0, 20),
                    'truncated' => count($previewItems) > 20,
                    'alreadyImported' => false,
                ];
            }

            foreach (array_chunk($countRows, 500) as $chunk) {
                DB::table('operations_stocktake_session_counts')->insert($chunk);
            }

            $revision = (int) $session->revision + 1;
            DB::table('operations_stocktake_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sessionId)
                ->where('revision', $session->revision)
                ->update(['revision' => $revision, 'updated_at' => $now]);

            $this->recordStagedStocktakeEvent(
                $sessionId,
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $actor,
                $revision,
                'counts_imported',
                [
                    'count' => count($countRows),
                    'round_number' => (int) $session->active_round,
                    'file_hash' => $fileHash,
                    'request_hash' => $requestHash,
                ],
                $eventKey,
            );
            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'operations.inventory.staged_stocktake_counts_imported',
                'operations_stocktake_session',
                $sessionId,
                ['round_number' => (int) $session->active_round, 'count' => count($countRows), 'file_hash' => $fileHash],
            );

            return count($countRows);
        });
    }

    /**
     * Export a blind-count template for every item still uncounted in the active
     * round. No balance or prior-round data is included.
     *
     * @return array{session:array<string,int>,items:array<int,array<string,int|string>>}
     */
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

                    $outMovementId = $this->applyStock(
                        $tenantId,
                        $workspaceId,
                        $productId,
                        (int) $item['source_warehouse_id'],
                        '-'.$quantity,
                        $baseKey.'-source-out',
                        (int) $actor->getKey(),
                        'branch_transfer_out',
                        'branch_operation_transfer',
                        $transferId,
                    );

                    $inMovementId = $this->applyStock(
                        $tenantId,
                        $workspaceId,
                        $productId,
                        $transitWarehouseId,
                        $quantity,
                        $baseKey.'-transit-in',
                        (int) $actor->getKey(),
                        'branch_transfer_in_transit',
                        'branch_operation_transfer',
                        $transferId,
                        null,
                        $transferUnitCost,
                        $transferCurrency,
                    );
                    $this->inventoryTraceability->transfer(
                        $tenantId, $workspaceId, $productId,
                        (int) $item['source_warehouse_id'], $transitWarehouseId,
                        $outMovementId, $inMovementId, $quantity, $actor,
                        'branch_operation_transfer', $transferId, $itemId,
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

                    $outMovementId = $this->applyStock(
                        $tenantId,
                        $workspaceId,
                        $productId,
                        $transitWarehouseId,
                        '-'.$quantity,
                        $baseKey.'-transit-out',
                        (int) $actor->getKey(),
                        'branch_transfer_out_transit',
                        'branch_operation_transfer',
                        $transferId,
                    );

                    $inMovementId = $this->applyStock(
                        $tenantId,
                        $workspaceId,
                        $productId,
                        (int) $item['destination_warehouse_id'],
                        $quantity,
                        $baseKey.'-destination-in',
                        (int) $actor->getKey(),
                        'branch_transfer_received',
                        'branch_operation_transfer',
                        $transferId,
                        null,
                        $transferUnitCost,
                        $transferCurrency,
                    );
                    $this->inventoryTraceability->transfer(
                        $tenantId, $workspaceId, $productId,
                        $transitWarehouseId, (int) $item['destination_warehouse_id'],
                        $outMovementId, $inMovementId, $quantity, $actor,
                        'branch_operation_transfer', $transferId, $itemId,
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

            $costCenterId = $kind === 'purchase' && filled($data['cost_center_id'] ?? null)
                ? (int) $data['cost_center_id']
                : null;
            if ($costCenterId !== null) {
                $costCenter = DB::table('cost_centers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $costCenterId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first(['id', 'branch_id']);

                $warehouseBranchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;
                $costCenterBranchId = $costCenter?->branch_id === null ? null : (int) $costCenter->branch_id;
                if (! $costCenter || ($costCenterBranchId !== null && $costCenterBranchId !== $warehouseBranchId)) {
                    throw ValidationException::withMessages([
                        'cost_center_id' => 'مرکز هزینه خرید باید فعال و در محدوده همین شعبه یا کل فضای کاری باشد.',
                    ]);
                }
            }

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

            $total = '0.0000';
            $lines = [];
            foreach ($data['items'] as $line) {
                $product = DB::table('operations_products')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $line['product_id'])->where('status', 'active')->first();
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

                $total = Decimal::add($total, $lineTotal);
                $lines[] = [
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
            }
            if (filled($data['idempotency_key'] ?? null) && DB::table($table)->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('idempotency_key', $data['idempotency_key'])->exists()) {
                throw ValidationException::withMessages(['idempotency_key' => 'این سفارش قبلاً ثبت شده است.']);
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
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if ($kind === 'sale') {
                $orderValues['price_list_id'] = $priceList?->id;
            } else {
                $orderValues['cost_center_id'] = $costCenterId;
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
            $items = DB::table($itemsTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where($foreignKey, $orderId)
                ->get(['quantity', 'unit_price']);

            foreach ($items as $orderItem) {
                $newTotal = Decimal::add($newTotal, Decimal::multiply((string) $orderItem->quantity, (string) $orderItem->unit_price));
            }

            DB::table($orderTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $orderId)
                ->update(['total_amount' => $newTotal, 'updated_at' => now()]);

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
                ->first();

            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'دریافت فقط در انبار فعال و متعلق به همین فضای کاری مجاز است.',
                ]);
            }
            if (DB::table('operations_purchase_receipts')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('idempotency_key', $data['idempotency_key'])->exists()) {
                throw ValidationException::withMessages(['idempotency_key' => 'این دریافت قبلاً ثبت شده است.']);
            }
            $receiptId = DB::table('operations_purchase_receipts')->insertGetId([
                'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'purchase_order_id' => $orderId,
                'warehouse_id' => $order->warehouse_id, 'idempotency_key' => $data['idempotency_key'],
                'created_by' => $actor->id, 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $received = false;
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
                $stockUnit = DB::table('operations_units')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', (int) $product->unit_id)
                    ->first();
                if (! $stockUnit) {
                    throw ValidationException::withMessages(['unit_id' => 'واحد پایه کالا برای دریافت پیدا نشد.']);
                }
                $already = DB::table('operations_purchase_receipt_items')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('purchase_order_item_id', $item->id)->sum('quantity');
                if (Decimal::compare(Decimal::add((string) $already, $quantity), (string) $item->quantity) > 0) {
                    throw ValidationException::withMessages(['quantity' => 'مقدار دریافت از مقدار سفارش بیشتر است.']);
                }
                if ($product->track_inventory) {
                    $organizationCurrency = strtoupper((string) DB::table('organizations')
                        ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
                        ->value('currency'));
                    $receiptCurrency = strtoupper((string) $order->currency);
                    if ($organizationCurrency === '' || $receiptCurrency !== $organizationCurrency) {
                        throw ValidationException::withMessages(['currency' => 'دریافت خرید با ارز عملیاتی Workspace یکسان نیست؛ ثبت نرخ تبدیل تأییدشده هنوز در دسترس نیست.']);
                    }
                    $movementId = $this->applyStock(
                        $tenant->id, $workspace->id, (int) $item->product_id, (int) $order->warehouse_id,
                        $quantity, hash('sha256', $data['idempotency_key'].':'.$item->id),
                        $actor->id, 'purchase_receipt', 'purchase_receipt', (int) $item->id, null,
                        (string) $item->unit_price, $receiptCurrency,
                        $quantity, (int) $stockUnit->id, '1.0000',
                    );
                }
                $receiptItemId = (int) DB::table('operations_purchase_receipt_items')->insertGetId([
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
                if ($product->track_inventory) {
                    $this->inventoryTraceability->registerInbound(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $item->product_id,
                        (int) $order->warehouse_id,
                        $movementId,
                        $quantity,
                        $actor,
                        'purchase_receipt_item',
                        (int) $receiptId,
                        $receiptItemId,
                        $line,
                    );
                }
                $received = true;
            }
            if (! $received) {
                throw ValidationException::withMessages(['items' => 'حداقل یک قلم برای دریافت لازم است.']);
            }
            $allItems = DB::table('operations_purchase_order_items')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('purchase_order_id', $orderId)->get();
            $complete = true;
            foreach ($allItems as $orderedItem) {
                $receivedQty = DB::table('operations_purchase_receipt_items')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('purchase_order_item_id', $orderedItem->id)->sum('quantity');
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

    public function postSale(int $workspaceId, int $orderId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $orderId, $actor, $data) {
            $branchIds = $this->branchIdsForOrder($workspaceId, 'operations_sales_orders', $orderId) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $order = DB::table('operations_sales_orders')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $orderId)->lockForUpdate()->first();
            if (! $order || $order->status !== 'draft') {
                throw ValidationException::withMessages(['order' => 'سفارش فروش قبلاً ثبت شده یا معتبر نیست.']);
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
                    $movementId = $this->applyStock(
                        $tenant->id,
                        $workspace->id,
                        (int) $line->product_id,
                        (int) $order->warehouse_id,
                        '-'.$line->quantity,
                        'sale:'.$orderId.':'.$line->id,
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
                    );
                    $this->inventoryTraceability->consume(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $line->product_id,
                        (int) $order->warehouse_id,
                        $movementId,
                        (string) $line->quantity,
                        $actor,
                        'sale_out',
                        'sale_order_item',
                        $orderId,
                        (int) $line->id,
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

            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.sale.posted', 'operations_sale_order', $orderId, [
                'branch_id' => $this->branchIdForWarehouse($tenant->id, $workspace->id, (int) $order->warehouse_id),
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

    public function returnPurchase(int $workspaceId, int $orderId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $orderId, $actor, $data) {
            $this->assertUniqueOrderItemLines($data['items'] ?? []);
            $branchIds = $this->branchIdsForOrder($workspaceId, 'operations_purchase_orders', $orderId) ?? [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            [$idempotencyKey, $reason] = $this->normalizedReturnRequest($data);
            $order = DB::table('operations_purchase_orders')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $orderId)->lockForUpdate()->first();
            if (! $order || ! in_array($order->status, ['partially_received', 'received'], true)) {
                throw ValidationException::withMessages(['order' => 'فقط سفارش دریافت‌شده قابل برگشت است.']);
            }
            if (DB::table('operations_purchase_returns')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('idempotency_key', $idempotencyKey)->exists()) {
                throw ValidationException::withMessages(['idempotency_key' => 'این برگشت خرید قبلاً ثبت شده است.']);
            }
            $returnId = DB::table('operations_purchase_returns')->insertGetId([
                'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'purchase_order_id' => $orderId,
                'idempotency_key' => $idempotencyKey, 'reason' => $reason,
                'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $returnTotal = '0.0000';
            foreach ($data['items'] as $line) {
                $item = DB::table('operations_purchase_order_items')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('purchase_order_id', $orderId)->where('id', $line['order_item_id'])->lockForUpdate()->first();
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'قلم سفارش معتبر نیست.']);
                }
                $received = DB::table('operations_purchase_receipt_items')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('purchase_order_item_id', $item->id)->sum('quantity');
                $available = Decimal::subtract((string) $received, (string) $item->returned_quantity);
                if (Decimal::compare((string) $line['quantity'], $available) > 0) {
                    throw ValidationException::withMessages(['quantity' => 'مقدار برگشت از مقدار دریافت‌شده باقی‌مانده بیشتر است.']);
                }
                $returnTotal = Decimal::add($returnTotal, Decimal::multiply((string) $line['quantity'], (string) $item->unit_price));
                $product = DB::table('operations_products')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $item->product_id)->first();
                if ($product->track_inventory) {
                    $movementId = $this->applyStock(
                        $tenant->id, $workspace->id, (int) $item->product_id, (int) $order->warehouse_id,
                        '-'.$line['quantity'], hash('sha256', $idempotencyKey.':'.$item->id), $actor->id,
                        'purchase_return', 'purchase_return', $returnId, $reason, null, null,
                        (string) $line['quantity'], $product->unit_id !== null ? (int) $product->unit_id : null, '1.0000000000',
                    );
                }
                DB::table('operations_purchase_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('purchase_order_id', $orderId)
                    ->where('id', $item->id)
                    ->update(['returned_quantity' => Decimal::add((string) $item->returned_quantity, (string) $line['quantity']), 'updated_at' => now()]);
                $returnItemId = (int) DB::table('operations_purchase_return_items')->insertGetId([
                    'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'purchase_return_id' => $returnId,
                    'purchase_order_item_id' => $item->id, 'quantity' => $line['quantity'], 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($product->track_inventory) {
                    $this->inventoryTraceability->consume(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $item->product_id,
                        (int) $order->warehouse_id,
                        $movementId,
                        (string) $line['quantity'],
                        $actor,
                        'purchase_return_out',
                        'purchase_return_item',
                        (int) $returnId,
                        $returnItemId,
                        ['purchase_order_item_id' => (int) $item->id],
                    );
                }
            }
            if (isset($data['refund_amount'])) {
                $this->assertFinanceWritePermission($workspace->getKey(), $actor);

                if (Decimal::compare((string) $data['refund_amount'], $returnTotal) !== 0) {
                    throw ValidationException::withMessages(['refund_amount' => 'مبلغ مالی باید برابر ارزش اقلام برگشتی باشد.']);
                }
                $category = DB::table('financial_categories')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $data['category_id'])->where('type', 'income')->where('is_active', true)->first();
                if (! $category) {
                    throw ValidationException::withMessages(['category_id' => 'دسته درآمد معتبر نیست.']);
                }
                $ledger = $this->financialTransactions->execute($workspace, $actor, ['type' => 'income', 'amount' => $data['refund_amount'], 'currency' => $order->currency, 'financial_account_id' => $data['financial_account_id'], 'category_id' => $category->id, 'branch_id' => DB::table('operations_warehouses')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $order->warehouse_id)->value('branch_id'), 'description' => 'دریافت برگشت خرید '.$order->number, 'occurred_at' => now(), 'idempotency_key' => hash('sha256', 'operations.purchase-return:'.$returnId)]);
                DB::table('operations_purchase_returns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $returnId)
                    ->update(['ledger_entry_id' => $ledger->id]);
            }
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.purchase.returned', 'operations_purchase_return', $returnId, [
                'branch_id' => $this->branchIdForWarehouse($tenant->id, $workspace->id, (int) $order->warehouse_id),
                'has_financial_entry' => isset($data['refund_amount']),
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
            if (DB::table('operations_sales_returns')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('idempotency_key', $idempotencyKey)->exists()) {
                throw ValidationException::withMessages(['idempotency_key' => 'این برگشت فروش قبلاً ثبت شده است.']);
            }
            $returnId = DB::table('operations_sales_returns')->insertGetId([
                'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'sale_order_id' => $orderId,
                'idempotency_key' => $idempotencyKey, 'reason' => $reason,
                'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $returnTotal = '0.0000';
            foreach ($data['items'] as $line) {
                $item = DB::table('operations_sales_order_items')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('sale_order_id', $orderId)->where('id', $line['order_item_id'])->lockForUpdate()->first();
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'قلم فروش معتبر نیست.']);
                }
                $available = Decimal::subtract((string) $item->quantity, (string) $item->returned_quantity);
                if (Decimal::compare((string) $line['quantity'], $available) > 0) {
                    throw ValidationException::withMessages(['quantity' => 'مقدار برگشت از مقدار فروخته‌شده باقی‌مانده بیشتر است.']);
                }
                $returnTotal = Decimal::add($returnTotal, Decimal::multiply((string) $line['quantity'], (string) $item->unit_price));
                $product = DB::table('operations_products')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $item->product_id)->first();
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

                    $movementId = $this->applyStock(
                        $tenant->id, $workspace->id, (int) $item->product_id, (int) $order->warehouse_id,
                        (string) $line['quantity'], hash('sha256', $idempotencyKey.':'.$item->id),
                        $actor->id, 'sale_return', 'sale_return', $returnId, null,
                        (string) $originalSaleMovement->unit_cost,
                        (string) $originalSaleMovement->valuation_currency,
                        (string) $line['quantity'],
                        $product->unit_id !== null ? (int) $product->unit_id : null,
                        '1.0000000000',
                    );
                }
                DB::table('operations_sales_order_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('sale_order_id', $orderId)
                    ->where('id', $item->id)
                    ->update(['returned_quantity' => Decimal::add((string) $item->returned_quantity, (string) $line['quantity']), 'updated_at' => now()]);
                $saleReturnItemId = (int) DB::table('operations_sales_return_items')->insertGetId([
                    'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'sale_return_id' => $returnId,
                    'sale_order_item_id' => $item->id, 'quantity' => $line['quantity'], 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($product->track_inventory) {
                    $this->inventoryTraceability->restoreSaleReturn(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        (int) $item->product_id,
                        (int) $order->warehouse_id,
                        $movementId,
                        (int) $orderId,
                        (int) $item->id,
                        (string) $line['quantity'],
                        $actor,
                        (int) $returnId,
                    );
                }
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

            if (isset($data['refund_amount'])) {
                $this->assertFinanceWritePermission($workspace->getKey(), $actor);

                if (Decimal::compare((string) $data['refund_amount'], $returnTotal) !== 0) {
                    throw ValidationException::withMessages(['refund_amount' => 'مبلغ بازپرداخت باید برابر ارزش اقلام برگشتی باشد.']);
                }
                $category = DB::table('financial_categories')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $data['category_id'])->where('type', 'expense')->where('is_active', true)->first();
                if (! $category) {
                    throw ValidationException::withMessages(['category_id' => 'دسته هزینه معتبر نیست.']);
                }
                $ledger = $this->financialTransactions->execute($workspace, $actor, ['type' => 'expense', 'amount' => $data['refund_amount'], 'currency' => $order->currency, 'financial_account_id' => $data['financial_account_id'], 'category_id' => $category->id, 'branch_id' => DB::table('operations_warehouses')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $order->warehouse_id)->value('branch_id'), 'description' => 'بازپرداخت برگشت فروش '.$order->number, 'occurred_at' => now(), 'idempotency_key' => hash('sha256', 'operations.sale-return:'.$returnId)]);
                DB::table('operations_sales_returns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $returnId)
                    ->update(['ledger_entry_id' => $ledger->id]);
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
                    'has_financial_entry' => isset($data['refund_amount']),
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
                'has_financial_entry' => isset($data['refund_amount']),
            ]);
        });
    }

    public function openShift(int $workspaceId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $actor, $data) {
            $this->assertFinanceWritePermission($workspaceId, $actor);
            $branchIds = ! empty($data['branch_id']) ? [(int) $data['branch_id']] : [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $account = DB::table('financial_accounts')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $data['financial_account_id'])->where('is_active', true)->lockForUpdate()->first();
            if (! empty($data['branch_id']) && ! DB::table('branches')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $data['branch_id'])->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه صندوق معتبر نیست.']);
            }
            if ($account && $account->branch_id !== null && (int) $account->branch_id !== (int) ($data['branch_id'] ?? 0)) {
                throw ValidationException::withMessages(['branch_id' => 'حساب صندوق به شعبه دیگری متصل است.']);
            }
            if (! $account) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب مالی فعال و معتبر نیست.']);
            }
            $exists = DB::table('operations_cash_shifts')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('financial_account_id', $account->id)->where('status', 'open')->lockForUpdate()->exists();
            if ($exists) {
                throw ValidationException::withMessages(['financial_account_id' => 'برای این حساب صندوق شیفت باز وجود دارد.']);
            }
            $id = DB::table('operations_cash_shifts')->insertGetId([
                'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'branch_id' => $data['branch_id'] ?? null,
                'financial_account_id' => $account->id, 'opened_by' => $actor->id, 'opening_amount' => $data['opening_amount'],
                'status' => 'open', 'opened_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.cash_shift.opened', 'operations_cash_shift', $id, [
                'branch_id' => isset($data['branch_id']) ? (int) $data['branch_id'] : null,
            ]);

            return $id;
        });
    }

    public function cashMovement(int $workspaceId, int $shiftId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $shiftId, $actor, $data) {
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
            if (! $shift || $shift->status !== 'open') {
                throw ValidationException::withMessages(['shift' => 'شیفت صندوق باز و معتبر نیست.']);
            }
            $existingMovement = DB::table('operations_cash_movements')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingMovement) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'این پرداخت قبلاً ثبت شده است.',
                ]);
            }
            $isIncome = $data['direction'] === 'in';
            $ledger = $this->financialTransactions->execute($workspace, $actor, [
                'type' => $isIncome ? 'income' : 'expense', 'amount' => $data['amount'],
                'currency' => $data['currency'], 'financial_account_id' => $shift->financial_account_id,
                'category_id' => $data['category_id'], 'branch_id' => $shift->branch_id,
                'description' => $data['reason'] ?? null, 'occurred_at' => now(),
                'idempotency_key' => hash('sha256', 'operations.cash-movement:'.$idempotencyKey),
            ]);
            try {
                DB::table('operations_cash_movements')->insert([
                    'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id, 'shift_id' => $shiftId,
                    'ledger_entry_id' => $ledger->id, 'direction' => $data['direction'], 'amount' => $data['amount'], 'reason' => $data['reason'] ?? null,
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
                'direction' => $data['direction'],
            ]);
        });
    }

    public function closeShift(int $workspaceId, int $shiftId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspaceId, $shiftId, $actor, $data) {
            $this->assertFinanceWritePermission($workspaceId, $actor);
            $tenantForShift = $this->currentTenant->require();
            $shiftBranchIds = DB::table('operations_cash_shifts')
                ->where('tenant_id', $tenantForShift->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $shiftId)
                ->value('branch_id');
            $branchIds = $shiftBranchIds !== null ? [(int) $shiftBranchIds] : [];
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true, $branchIds);
            $shift = DB::table('operations_cash_shifts')->where('tenant_id', $tenant->id)->where('workspace_id', $workspace->id)->where('id', $shiftId)->lockForUpdate()->first();
            if (! $shift || $shift->status !== 'open') {
                throw ValidationException::withMessages(['shift' => 'این شیفت قبلاً بسته شده است.']);
            }
            DB::table('operations_cash_shifts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $shiftId)
                ->update(['status' => 'closed', 'closing_amount' => $data['closing_amount'], 'closed_by' => $actor->id, 'closed_at' => now(), 'updated_at' => now()]);
            $this->audit($tenant->id, $workspace->id, $actor->id, 'operations.cash_shift.closed', 'operations_cash_shift', $shiftId, [
                'branch_id' => $shift->branch_id === null ? null : (int) $shift->branch_id,
            ]);
        });
    }
}
