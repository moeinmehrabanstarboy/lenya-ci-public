<?php

namespace App\Http\Middleware;

use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Backgrounds\DashboardThemeService;
use App\Support\Backgrounds\DashboardBackgroundConfiguration;
use App\Services\Subscriptions\EntitlementService;
use App\Services\UserPreferences\UserPreferenceService;
use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $isGrowthPlatformAdmin = $user !== null
            && in_array(
                (int) $user->getAuthIdentifier(),
                config('growth.platform_admin_ids', []),
                true,
            );
        $tenant = $user ? app(CurrentTenant::class)->get() : null;

        // This cross-Tenant projection is deliberately membership-only: it lists
        // a Workspace only when the authenticated user has both an active
        // Workspace membership and a Tenant membership for that same Tenant.
        $availableWorkspaces = $user
            ? DB::table('workspaces')
                ->join('workspace_user as workspace_membership', function ($join) use ($user): void {
                    $join->on('workspace_membership.workspace_id', '=', 'workspaces.id')
                        ->on('workspace_membership.tenant_id', '=', 'workspaces.tenant_id')
                        ->where('workspace_membership.user_id', '=', $user->getKey())
                        ->where('workspace_membership.status', '=', 'active');
                })
                ->join('tenant_user as tenant_membership', function ($join) use ($user): void {
                    $join->on('tenant_membership.tenant_id', '=', 'workspaces.tenant_id')
                        ->where('tenant_membership.user_id', '=', $user->getKey())
                        ->where('tenant_membership.status', '=', 'active');
                })
                ->join('tenants', 'tenants.id', '=', 'workspaces.tenant_id')
                ->whereNull('workspaces.archived_at')
                ->orderBy('tenants.name')
                ->orderBy('workspaces.type')
                ->orderBy('workspaces.name')
                ->get([
                    'workspaces.id',
                    'workspaces.tenant_id',
                    'workspaces.type',
                    'workspaces.name',
                    'workspace_membership.role',
                    'tenants.name as tenant_name',
                ])
                ->map(fn ($workspace) => [
                    'id' => (int) $workspace->id,
                    'tenantId' => (int) $workspace->tenant_id,
                    'tenantName' => $workspace->tenant_name,
                    'type' => $workspace->type,
                    'name' => $workspace->name,
                    'role' => $workspace->role,
                ])->values()
            : collect();

        $tenants = $user
            ? $user->tenants()->get(['tenants.id', 'tenants.name'])
                ->map(fn ($item) => [
                    'id' => $item->id,
                    'name' => $item->name,
                ])->values()
            : [];

        // This is always the authenticated user's own personal space,
        // never the personal workspace of the currently-selected Tenant.
        $personalTenant = $user?->personalTenant()->first();
        $personalWorkspace = null;

        if (
            $user
            && $personalTenant
            && (int) $personalTenant->personal_owner_id === (int) $user->getKey()
        ) {
            $candidatePersonalWorkspace = $personalTenant->personalWorkspace()
                ->withoutGlobalScopes()
                ->where('personal_tenant_id', $personalTenant->getKey())
                ->whereNull('archived_at')
                ->withCount(['branches', 'branches as active_branches_count' => fn ($query) => $query->where('status', 'active')])
                ->first();

            $hasPersonalOwnerMembership = $candidatePersonalWorkspace !== null
                && DB::table('tenant_user')
                    ->where('tenant_id', $personalTenant->getKey())
                    ->where('user_id', $user->getKey())
                    ->where('role', 'owner')
                    ->exists()
                && DB::table('workspace_user')
                    ->where('tenant_id', $personalTenant->getKey())
                    ->where('workspace_id', $candidatePersonalWorkspace->getKey())
                    ->where('user_id', $user->getKey())
                    ->where('role', 'owner')
                    ->where('status', 'active')
                    ->exists();

            if ($hasPersonalOwnerMembership) {
                $personalWorkspace = [
                    'id' => (int) $candidatePersonalWorkspace->getKey(),
                    'type' => 'personal',
                    'role' => 'owner',
                    'workspaceProfile' => null,
                    'workspaceProfileFamily' => null,
                    'name' => $candidatePersonalWorkspace->name,
                    'slug' => $candidatePersonalWorkspace->slug,
                    'archivedAt' => null,
                    'branches_count' => (int) $candidatePersonalWorkspace->branches_count,
                    'active_branches_count' => (int) $candidatePersonalWorkspace->active_branches_count,
                    'isArchived' => false,
                    'isReadOnly' => false,
                    'canRestore' => false,
                    'canViewWorkspaceSettings' => false,
                    'canViewBranches' => false,
                    'canViewMembers' => false,
                    'canViewFinancialAccounts' => true,
                    'canManageWorkspaceSettings' => false,
                    'canManageBranches' => false,
                    'canManageMembers' => false,
                    'canInviteMembers' => false,
                    'canManageFinancialAccounts' => true,
                    'canReadOperations' => false,
                    'canUseWorkspaceWideOperations' => false,
                    'canWriteOperations' => false,
                    'canReadManufacturing' => false,
                    'canWriteManufacturing' => false,
                    'canReadProjects' => false,
                    'canWriteProjects' => false,
                    'canReadRestaurant' => false,
                    'canWriteRestaurant' => false,
                    'canReadStore' => false,
                    'canAccessStore' => false,
                    'canWriteStore' => false,
                    'canReadGaming' => false,
                    'canWriteGaming' => false,
                    'canReadHospitality' => false,
                    'canWriteHospitality' => false,
                    'canViewReports' => false,
                    'organization' => null,
                ];
            }
        }

        $workspaces = $tenant
            ? $user->workspaces()
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('status', 'active')
                ->orderBy('workspaces.id')
                ->with(['organization:id,workspace_id,name,business_type,industry_type,contracting_type'])
                ->withCount([
                    'branches',
                    'branches as active_branches_count' => fn ($query) => $query->where('status', 'active'),
                ])
                ->get(['workspaces.id', 'workspaces.tenant_id', 'workspaces.type', 'workspaces.name', 'workspaces.slug', 'workspaces.archived_at', 'workspaces.workspace_profile'])
                ->map(fn ($workspace) => [
                    'id' => $workspace->id,
                    'type' => $workspace->type,
                    'role' => $workspace->pivot->role,
                    'name' => $workspace->name,
                    'slug' => $workspace->slug,
                    'archivedAt' => $workspace->archived_at?->toIso8601String(),
                    'branches_count' => $workspace->branches_count,
                    'active_branches_count' => $workspace->active_branches_count,
                    'workspaceProfile' => $workspace->type === 'business'
                        ? (
                            WorkspaceProfileCatalog::find((string) $workspace->workspace_profile)
                            ?? WorkspaceProfileCatalog::find(
                                WorkspaceProfileCatalog::profileForBusinessType(
                                    $workspace->organization?->business_type,
                                ),
                            )
                        )
                        : null,
                    'organization' => $workspace->organization
                        ? [
                            'name' => $workspace->organization->name,
                            'business_type' => $workspace->organization->business_type,
                            'industry_type' => $workspace->organization->industry_type,
                            'contracting_type' => $workspace->organization->contracting_type,
                        ]
                        : null,
                ])->values()
            : [];

        $entitlementSnapshot = $tenant
            ? app(EntitlementService::class)->snapshotForTenant($tenant)
            : null;
        $subscription = $entitlementSnapshot['subscription'] ?? null;
        $businessWorkspaceQuota = $entitlementSnapshot['quotas'][EntitlementService::QUOTA_BUSINESS_WORKSPACES] ?? [
            'mode' => 'none',
            'limit' => 0,
            'used' => 0,
            'remaining' => 0,
        ];
        $businessWorkspaceMode = $businessWorkspaceQuota['mode'];
        $businessWorkspaceLimit = $businessWorkspaceQuota['limit'];
        $businessWorkspaceCount = (int) $businessWorkspaceQuota['used'];

        $isTenantOwner = $tenant && $user->tenants()
            ->whereKey($tenant->getKey())
            ->wherePivot('role', 'owner')
            ->exists();

        $businessWorkspaceCanCreate = $isTenantOwner
            && ($subscription['is_effective'] ?? false)
            && (
                $businessWorkspaceMode === 'multi'
                || (
                    $businessWorkspaceLimit !== null
                    && $businessWorkspaceCount < $businessWorkspaceLimit
                )
            );

        $writableBusinessWorkspaceIds = collect(
            $entitlementSnapshot['writable_business_workspace_ids'] ?? []
        );
        $hasWorkspaceModuleEntitlement = array_key_exists(
            'workspace_modules',
            $entitlementSnapshot['features'] ?? [],
        );
        $licensedWorkspaceModules = $entitlementSnapshot['features']['workspace_modules']['modules'] ?? [];
        $moduleIsLicensed = static fn (string $module): bool => ! $hasWorkspaceModuleEntitlement
            || (
                is_array($licensedWorkspaceModules)
                && in_array($module, $licensedWorkspaceModules, true)
            );

        $personalFinanceEnabled = $user !== null
            && $tenant !== null
            && (int) $tenant->personal_owner_id === (int) $user->getKey();
        $permissions = app(WorkspacePermission::class);
        $activeTenantId = $tenant?->getKey();
        $activeUserId = $user?->getKey();
        $branchMembershipRolesByWorkspace = $activeTenantId !== null && $activeUserId !== null
            ? DB::table('branch_memberships as membership')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'membership.branch_id')
                        ->on('branches.tenant_id', '=', 'membership.tenant_id')
                        ->on('branches.workspace_id', '=', 'membership.workspace_id');
                })
                ->where('membership.tenant_id', $activeTenantId)
                ->where('membership.user_id', $activeUserId)
                ->where('membership.status', 'active')
                ->where('branches.status', 'active')
                ->orderByDesc('membership.is_default')
                ->orderBy('membership.branch_id')
                ->get([
                    'membership.workspace_id',
                    'membership.role',
                    'membership.branch_id',
                    'membership.is_default',
                ])
                ->groupBy('workspace_id')
            : collect();

        $workspaceIds = collect($workspaces)
            ->where('type', 'business')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        // Keep Workspace entry points aligned with the authoritative pack
        // installation state. Missing rows remain compatible with older
        // workspaces; disabled or broken installations fail closed in the UI.
        $industryPackManifests = app(IndustryPackRegistry::class)->all();
        $industryPackStatuses = $tenant && $workspaceIds !== [] && Schema::hasTable('industry_pack_installations')
            ? DB::table('industry_pack_installations')
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('workspace_id', $workspaceIds)
                ->get(['workspace_id', 'pack_id', 'status', 'enabled_modules'])
                ->mapWithKeys(static function ($installation): array {
                    $enabledModules = $installation->enabled_modules;

                    if (is_string($enabledModules)) {
                        $enabledModules = json_decode($enabledModules, true);
                    }

                    return [
                        $installation->workspace_id.':'.$installation->pack_id => [
                            'status' => $installation->status,
                            'enabled_modules' => $enabledModules,
                        ],
                    ];
                })
                ->all()
            : [];

        // Resolve only the actual owner membership for the business spaces
        // already scoped to the current Tenant. No personal workspace or
        // foreign Tenant owner identity is exposed through this projection.
        $workspaceOwnerNames = $tenant && $workspaceIds !== []
            ? DB::table('workspace_user as owners')
                ->join('users as workspace_owners', 'workspace_owners.id', '=', 'owners.user_id')
                ->where('owners.tenant_id', $tenant->getKey())
                ->whereIn('owners.workspace_id', $workspaceIds)
                ->where('owners.role', 'owner')
                ->where('owners.status', 'active')
                ->pluck('workspace_owners.name', 'owners.workspace_id')
            : collect();

        $workspaces = collect($workspaces)
            ->map(function (array $workspace) use ($workspaceOwnerNames): array {
                if ($workspace['type'] !== 'business') {
                    return $workspace;
                }

                $workspace['ownerName'] = $workspaceOwnerNames->get($workspace['id']);
                $workspace['isCollaborative'] = $workspace['role'] !== 'owner';

                return $workspace;
            })
            ->values();

        $workspaceSummaries = collect($workspaces)
            ->map(function (array $workspace) use (
                $activeTenantId,
                $writableBusinessWorkspaceIds,
                $personalFinanceEnabled,
                $permissions,
                $branchMembershipRolesByWorkspace,
                $moduleIsLicensed,
                $industryPackStatuses,
                $industryPackManifests,
            ): array {
                $isBusiness = $workspace['type'] === 'business';
                $isArchived = $workspace['archivedAt'] !== null;
                $profileFamily = $workspace['workspaceProfile']['family']
                    ?? ($isBusiness ? 'commercial' : null);
                $profileModules = $workspace['workspaceProfile']['modules'] ?? [];
                $profileId = $workspace['workspaceProfile']['id'] ?? null;
                $packStatusKey = is_string($profileId)
                    ? $workspace['id'].':'.$profileId
                    : null;
                $packManifest = is_string($profileId)
                    ? ($industryPackManifests[$profileId] ?? null)
                    : null;
                $packState = $packStatusKey !== null
                    ? ($industryPackStatuses[$packStatusKey] ?? null)
                    : null;
                $manifestModules = $packManifest
                    ? [...$packManifest->requiredModules(), ...$packManifest->optionalModules()]
                    : $profileModules;
                $storedEnabledModules = is_array($packState)
                    ? ($packState['enabled_modules'] ?? null)
                    : null;
                // Null means a pre-selection installation; preserve all modules
                // for backward compatibility. Invalid JSON fails closed.
                $enabledModules = $storedEnabledModules === null
                    ? $manifestModules
                    : (is_array($storedEnabledModules) && array_is_list($storedEnabledModules)
                        ? $storedEnabledModules
                        : []);
                $moduleIsAvailable = static fn (string $module): bool => $moduleIsLicensed($module)
                    && (! $isBusiness || in_array($module, $enabledModules, true));
                $industryPackCompatible = ! $isBusiness
                    || ($packManifest?->isPlatformCompatible() ?? false);
                $industryPackActive = ! $isBusiness
                    || ($industryPackCompatible
                        && $packStatusKey !== null
                        && (is_array($packState) ? ($packState['status'] ?? 'needs_repair') : 'active') === 'active');
                $isReadOnly = $isBusiness
                    && (
                        $isArchived
                        || ! $writableBusinessWorkspaceIds->contains((int) $workspace['id'])
                    );
                $businessType = $workspace['organization']['business_type'] ?? null;
                $isRestaurant = $isBusiness && in_array($businessType, ['restaurant', 'cafe'], true);
                $isStore = $isBusiness && in_array($businessType, ['retail', 'store', 'shop', 'market'], true);
                $isGaming = $isBusiness && in_array($businessType, ['gaming', 'gaming_center', 'game_net', 'game-net', 'گیم نت', 'گیم‌نت'], true);
                $isHospitality = $isBusiness && in_array($businessType, [
                    'hotel', 'hospitality', 'accommodation', 'lodging',
                    'guest_house', 'guesthouse', 'resort', 'hotel_guesthouse',
                    'هتل', 'اقامتگاه', 'هتل و اقامتگاه',
                ], true);
                $isRentalGoods = $isBusiness
                    && ($profileId === 'commercial.rental_goods' || $businessType === 'rental_goods');
                $isWorkspaceManager = $isBusiness
                    && ! $isArchived
                    && $permissions->allows($workspace['role'], 'workspace.manage', (int) $workspace['id']);
                $canViewFinanceRole = (! $isBusiness || ($industryPackActive && $moduleIsAvailable('finance')))
                    && $permissions->allows($workspace['role'], 'finance.view', (int) $workspace['id']);
                $canManageFinanceRole = (! $isBusiness || ($industryPackActive && $moduleIsAvailable('finance')))
                    && $permissions->allows($workspace['role'], 'finance.manage', (int) $workspace['id']);
                $canViewBranchesRole = $isBusiness
                    && $industryPackActive
                    && $moduleIsAvailable('branches')
                    && $permissions->allows($workspace['role'], 'branches.view', (int) $workspace['id']);
                $canManageBranchesRole = $isBusiness
                    && $industryPackActive
                    && $moduleIsAvailable('branches')
                    && $permissions->allows($workspace['role'], 'branches.manage', (int) $workspace['id']);
                $canViewMembersRole = $isBusiness
                    && $industryPackActive
                    && $moduleIsAvailable('members')
                    && $permissions->allows($workspace['role'], 'members.view', (int) $workspace['id']);
                $canManageMembersRole = $isBusiness
                    && $industryPackActive
                    && $moduleIsAvailable('members')
                    && $permissions->allows($workspace['role'], 'members.manage', (int) $workspace['id']);
                $operationsPermission = $isStore ? 'store' : 'operations';
                $canReadBusinessOperations = $industryPackActive
                    && in_array('operations', $profileModules, true)
                    && $moduleIsAvailable($operationsPermission)
                    && $permissions->allows($workspace['role'], $operationsPermission.'.view', (int) $workspace['id']);
                $canWriteBusinessOperations = $industryPackActive
                    && in_array('operations', $profileModules, true)
                    && $moduleIsAvailable($operationsPermission)
                    && $permissions->allows($workspace['role'], $operationsPermission.'.manage', (int) $workspace['id']);
                $canReadManufacturing = $industryPackActive
                    && $profileFamily === 'industrial'
                    && in_array('manufacturing', $profileModules, true)
                    && $moduleIsAvailable('manufacturing')
                    && $permissions->allows($workspace['role'], 'manufacturing.view', (int) $workspace['id']);
                $canWriteManufacturing = $industryPackActive
                    && $profileFamily === 'industrial'
                    && in_array('manufacturing', $profileModules, true)
                    && $moduleIsAvailable('manufacturing')
                    && $permissions->allows($workspace['role'], 'manufacturing.manage', (int) $workspace['id']);
                $canReadProjects = $industryPackActive
                    && $profileFamily === 'contracting'
                    && in_array('projects', $profileModules, true)
                    && $moduleIsAvailable('projects')
                    && $permissions->allows($workspace['role'], 'projects.view', (int) $workspace['id']);
                $canWriteProjects = $industryPackActive
                    && $profileFamily === 'contracting'
                    && in_array('projects', $profileModules, true)
                    && $moduleIsAvailable('projects')
                    && $permissions->allows($workspace['role'], 'projects.manage', (int) $workspace['id']);
                $branchMemberships = $branchMembershipRolesByWorkspace
                    ->get($workspace['id'], collect());
                $hasAnyBranchMembership = $branchMemberships->isNotEmpty();
                $hasScopedBranchManagement = $branchMemberships->contains(
                    fn ($membership): bool => in_array(
                        $membership->role,
                        ['branch_manager', 'organization_manager'],
                        true,
                    ),
                );

                $hasPayrollBranchScope = $hasAnyBranchMembership
                    || in_array($workspace['role'], ['owner', 'admin'], true);
                $canReadPayroll = $isBusiness
                    && $industryPackActive
                    && ! $isArchived
                    && $hasPayrollBranchScope
                    && $permissions->allows($workspace['role'], 'payroll.view', (int) $workspace['id']);
                $canViewPayrollCompensation = $canReadPayroll
                    && $permissions->allows($workspace['role'], 'payroll.compensation.view', (int) $workspace['id']);
                $canManagePayroll = $canReadPayroll
                    && ! $isReadOnly
                    && $permissions->allows($workspace['role'], 'payroll.manage', (int) $workspace['id']);
                $canReadLoyalty = $isBusiness
                    && $industryPackActive
                    && ! $isArchived
                    && $permissions->allows($workspace['role'], 'operations.view', (int) $workspace['id'])
                    && (
                        ! $hasAnyBranchMembership
                        || in_array($workspace['role'], ['owner', 'admin', 'manager'], true)
                    );

                $workspace['workspaceProfileFamily'] = $profileFamily;
                $workspace['isArchived'] = $isArchived;
                $workspace['canRestore'] = $isArchived
                    && $workspace['role'] === 'owner'
                    && $writableBusinessWorkspaceIds->contains((int) $workspace['id']);
                $workspace['isReadOnly'] = $isReadOnly;
                $workspace['canViewWorkspaceSettings'] = $isWorkspaceManager;
                $workspace['canViewBranches'] = $isBusiness && ! $isArchived && $canViewBranchesRole;
                $workspace['canViewMembers'] = $isBusiness && ! $isArchived && $canViewMembersRole;
                $workspace['canViewFinancialAccounts'] = ! $isArchived
                    && $canViewFinanceRole
                    && ($isBusiness || $personalFinanceEnabled);
                $workspace['canManageWorkspaceSettings'] = $isWorkspaceManager && ! $isReadOnly;
                $workspace['canManageBranches'] = $isBusiness
                    && ! $isArchived
                    && $canManageBranchesRole
                    && ! $isReadOnly;
                $workspace['canManageMembers'] = $isBusiness && ! $isArchived && $canManageMembersRole;
                $workspace['canInviteMembers'] = $isBusiness
                    && ! $isArchived
                    && $canManageMembersRole
                    && ! $isReadOnly;
                $workspace['canManageFinancialAccounts'] = ! $isArchived
                    && $canManageFinanceRole
                    && ($isBusiness ? ! $isReadOnly : $personalFinanceEnabled);
                $workspace['canReadOperations'] = $isBusiness
                    && ! $isArchived
                    && $canReadBusinessOperations;
                $workspace['canUseWorkspaceWideOperations'] = $isBusiness
                    && ! $isArchived
                    && $canReadBusinessOperations
                    && (
                        in_array($workspace['role'], ['owner', 'admin', 'manager'], true)
                        || ! $hasAnyBranchMembership
                    );
                $workspace['canWriteOperations'] = $isBusiness
                    && ! $isArchived
                    && $canWriteBusinessOperations
                    && ! $isReadOnly;
                $workspace['canReadManufacturing'] = $isBusiness && ! $isArchived && $canReadManufacturing;
                $workspace['canWriteManufacturing'] = $isBusiness && ! $isArchived && $canWriteManufacturing && ! $isReadOnly;
                $workspace['canReadProjects'] = $isBusiness && ! $isArchived && $canReadProjects;
                $workspace['canWriteProjects'] = $isBusiness && ! $isArchived && $canWriteProjects && ! $isReadOnly;
                $workspace['canReadPayroll'] = $canReadPayroll;
                $workspace['canViewPayrollCompensation'] = $canViewPayrollCompensation;
                $workspace['canManagePayroll'] = $canManagePayroll;
                $workspace['canReadLoyalty'] = $canReadLoyalty;
                $workspace['canReadRestaurant'] = $industryPackActive && ! $isArchived
                    && $moduleIsAvailable('restaurant')
                    && in_array('restaurant', $profileModules, true)
                    && $isRestaurant
                    && ($permissions->allows($workspace['role'], 'restaurant.view', (int) $workspace['id'])
                        || $hasAnyBranchMembership);
                $workspace['canWriteRestaurant'] = $industryPackActive && ! $isArchived
                    && $moduleIsAvailable('restaurant')
                    && in_array('restaurant', $profileModules, true)
                    && $isRestaurant
                    && ($permissions->allows($workspace['role'], 'restaurant.manage', (int) $workspace['id'])
                        || $hasScopedBranchManagement)
                    && ! $isReadOnly;
                $workspace['canReadStore'] = $industryPackActive && ! $isArchived
                    && $moduleIsAvailable('store')
                    && in_array('store', $profileModules, true)
                    && $isStore
                    && $permissions->allows($workspace['role'], 'store.view', (int) $workspace['id']);
                $workspace['canAccessStore'] = $workspace['canReadStore'];
                $workspace['canWriteStore'] = $industryPackActive && ! $isArchived
                    && $moduleIsAvailable('store')
                    && in_array('store', $profileModules, true)
                    && $isStore
                    && ($permissions->allows($workspace['role'], 'store.manage', (int) $workspace['id'])
                        || $hasScopedBranchManagement)
                    && ! $isReadOnly;
                $workspace['canReadGaming'] = $industryPackActive && ! $isArchived
                    && $moduleIsAvailable('gaming')
                    && in_array('gaming', $profileModules, true)
                    && $isGaming
                    && ($permissions->allows($workspace['role'], 'gaming.view', (int) $workspace['id'])
                        || $hasAnyBranchMembership);
                $workspace['canWriteGaming'] = $industryPackActive && ! $isArchived
                    && $moduleIsAvailable('gaming')
                    && in_array('gaming', $profileModules, true)
                    && $isGaming
                    && ($permissions->allows($workspace['role'], 'gaming.manage', (int) $workspace['id'])
                        || $hasScopedBranchManagement)
                    && ! $isReadOnly;
                $workspace['canReadHospitality'] = $industryPackActive && ! $isArchived
                    && $moduleIsAvailable('hospitality')
                    && in_array('hospitality', $profileModules, true)
                    && $isHospitality
                    && ($permissions->allows($workspace['role'], 'hospitality.view', (int) $workspace['id'])
                        || $hasAnyBranchMembership);
                $workspace['canWriteHospitality'] = $industryPackActive && ! $isArchived
                    && $moduleIsAvailable('hospitality')
                    && in_array('hospitality', $profileModules, true)
                    && $isHospitality
                    && ($permissions->allows($workspace['role'], 'hospitality.manage', (int) $workspace['id'])
                        || $hasScopedBranchManagement)
                    && ! $isReadOnly;
                $workspace['canReadRental'] = $industryPackActive && ! $isArchived
                    && $moduleIsAvailable('rental')
                    && in_array('rental', $profileModules, true)
                    && $isRentalGoods
                    && ($permissions->allows($workspace['role'], 'rental.view', (int) $workspace['id'])
                        || $hasAnyBranchMembership);
                $workspace['canWriteRental'] = $industryPackActive && ! $isArchived
                    && $moduleIsAvailable('rental')
                    && in_array('rental', $profileModules, true)
                    && $isRentalGoods
                    && ($permissions->allows($workspace['role'], 'rental.manage', (int) $workspace['id'])
                        || $hasScopedBranchManagement)
                    && ! $isReadOnly;
                $workspace['canViewReports'] = $industryPackActive && ! $isArchived
                    && in_array('reports', $profileModules, true)
                    && $moduleIsAvailable('reports')
                    && $permissions->allows($workspace['role'], 'reports.view', (int) $workspace['id']);

                $selectedBranchMembership = $branchMemberships->firstWhere('is_default', true)
                    ?? $branchMemberships->first();
                $defaultBranchId = $selectedBranchMembership?->branch_id;

                if (
                    $defaultBranchId === null
                    && (
                        $workspace['canReadRestaurant']
                        || $workspace['canReadGaming']
                        || $workspace['canReadHospitality']
                        || $workspace['canReadRental']
                    )
                ) {
                    $defaultBranchId = DB::table('branches')
                        ->where('tenant_id', $activeTenantId)
                        ->where('workspace_id', $workspace['id'])
                        ->where('is_main', true)
                        ->where('status', 'active')
                        ->value('id');
                }

                $workspace['defaultBranchId'] = $defaultBranchId === null
                    ? null
                    : (int) $defaultBranchId;

                return $workspace;
            })
            ->values();

        $workspaces = $workspaceSummaries
            ->reject(fn (array $workspace): bool => $workspace['isArchived'])
            ->values();

        // Archived workspaces are kept out of the active workspace list and
        // shown only to their owners in the dedicated archive section.
        $archivedWorkspaces = $workspaceSummaries
            ->filter(fn (array $workspace): bool => $workspace['isArchived']
                && $workspace['type'] === 'business'
                && $workspace['role'] === 'owner')
            ->values();

        $currentWorkspaceId = app(CurrentWorkspace::class)->id();
        $currentWorkspace = $currentWorkspaceId === null
            ? null
            : $workspaces->firstWhere('id', $currentWorkspaceId);
        $workspaceBrand = null;

        if ($user !== null && $tenant !== null
            && $currentWorkspace !== null
            && $currentWorkspace['type'] === 'business') {
            $brandRow = Schema::hasTable('workspace_brands')
                ? DB::table('workspace_brands')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $currentWorkspaceId)
                    ->first()
                : null;
            $organizationName = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $currentWorkspaceId)
                ->value('name');

            $workspaceBrand = [
                'workspaceId' => (int) $currentWorkspaceId,
                'displayName' => filled($brandRow?->display_name)
                    ? $brandRow->display_name
                    : (is_string($organizationName) && $organizationName !== ''
                        ? $organizationName
                        : $currentWorkspace['name']),
                'slogan' => $brandRow?->slogan,
                'logoUrl' => $brandRow?->primary_logo_asset_id
                    ? route('workspaces.branding.assets.show', [
                        'workspace' => $currentWorkspaceId,
                        'asset' => $brandRow->primary_logo_asset_id,
                    ])
                    : null,
                'lightLogoUrl' => $brandRow?->light_logo_asset_id
                    ? route('workspaces.branding.assets.show', [
                        'workspace' => $currentWorkspaceId,
                        'asset' => $brandRow->light_logo_asset_id,
                    ])
                    : null,
                'darkLogoUrl' => $brandRow?->dark_logo_asset_id
                    ? route('workspaces.branding.assets.show', [
                        'workspace' => $currentWorkspaceId,
                        'asset' => $brandRow->dark_logo_asset_id,
                    ])
                    : null,
                'symbolLogoUrl' => $brandRow?->symbol_logo_asset_id
                    ? route('workspaces.branding.assets.show', [
                        'workspace' => $currentWorkspaceId,
                        'asset' => $brandRow->symbol_logo_asset_id,
                    ])
                    : null,
            ];
        }

        $pendingOwnershipTransfers = $user
            ? WorkspaceOwnershipTransfer::withoutGlobalScopes()
                ->join('tenant_user', function ($join) use ($user): void {
                    $join->on('tenant_user.tenant_id', '=', 'workspace_ownership_transfers.tenant_id')
                        ->where('tenant_user.user_id', '=', $user->getKey());
                })
                ->leftJoin('tenants', 'tenants.id', '=', 'workspace_ownership_transfers.tenant_id')
                ->leftJoin('workspaces', function ($join): void {
                    $join->on('workspaces.id', '=', 'workspace_ownership_transfers.workspace_id')
                        ->on('workspaces.tenant_id', '=', 'workspace_ownership_transfers.tenant_id');
                })
                ->leftJoin('users as ownership_transfer_sender', 'ownership_transfer_sender.id', '=', 'workspace_ownership_transfers.from_user_id')
                ->where('workspace_ownership_transfers.to_user_id', $user->getKey())
                ->where('workspace_ownership_transfers.status', 'pending')
                ->where('workspace_ownership_transfers.expires_at', '>', now())
                ->select([
                    'workspace_ownership_transfers.*',
                    'tenants.name as tenant_name',
                    'workspaces.name as workspace_name',
                    'ownership_transfer_sender.name as sender_name',
                ])
                ->orderBy('workspace_ownership_transfers.expires_at')
                ->get()
                ->map(fn (WorkspaceOwnershipTransfer $transfer) => [
                    'id' => $transfer->id,
                    'tenantId' => $transfer->tenant_id,
                    'tenantName' => $transfer->tenant_name,
                    'workspaceId' => $transfer->workspace_id,
                    'workspaceName' => $transfer->workspace_name,
                    'senderName' => $transfer->sender_name,
                    'expiresAt' => $transfer->expires_at->toIso8601String(),
                ])->values()
            : collect();

        $announcementTablesReady = Schema::hasTable('platform_announcements')
            && Schema::hasTable('platform_announcement_user')
            && Schema::hasColumn('platform_announcement_user', 'archived_at')
            && Schema::hasColumn('platform_announcements', 'category');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'dashboardBackground' => fn () => $user !== null
                ? app(DashboardThemeService::class)->configurationFor($user)
                : DashboardBackgroundConfiguration::defaults(),
            'dashboardThemeStore' => fn () => $user !== null && $request->routeIs('appearance.edit')
                ? app(DashboardThemeService::class)->storeFor($user)
                : null,
            'locale' => app()->getLocale(),
            'direction' => app()->getLocale() === 'fa' ? 'rtl' : 'ltr',
            'auth' => ['user' => $user],
            'uxPreferences' => fn () => $user === null
                ? ['palette' => 'default']
                : app(UserPreferenceService::class)->forUser($user),
            'userActivityTimezone' => $user && Schema::hasColumn('users', 'activity_timezone')
                ? ($user->activity_timezone ?: config('app.timezone', 'UTC'))
                : config('app.timezone', 'UTC'),
            'intelligenceAnalyticsEnabled' => $user !== null
                && $user->disabled_at === null,
            'workspaceBrand' => $workspaceBrand,
            'growth' => [
                'isPlatformAdmin' => $isGrowthPlatformAdmin,
            ],
            'announcements' => fn () => $user && $announcementTablesReady ? [
                'unreadCount' => DB::table('platform_announcement_user')->where('user_id', $user->getKey())->whereNull('archived_at')->whereNull('read_at')->count(),
                'recent' => DB::table('platform_announcement_user as recipient')
                    ->join('platform_announcements as announcement', 'announcement.id', '=', 'recipient.announcement_id')
                    ->where('recipient.user_id', $user->getKey())
                    ->whereNull('recipient.archived_at')
                    ->select('announcement.id', 'announcement.title', 'announcement.body', 'announcement.created_at', 'announcement.category', 'recipient.read_at')
                    ->orderByDesc('announcement.created_at')->limit(5)->get(),
            ] : ['unreadCount' => 0, 'recent' => []],
            'tenancy' => [
                'currentTenant' => $tenant
                    ? ['id' => $tenant->id, 'name' => $tenant->name]
                    : null,
                'isTenantOwner' => (bool) $isTenantOwner,
                'tenants' => $tenants,
                'personalWorkspace' => $personalWorkspace,
                'workspaces' => $workspaces,
                'availableWorkspaces' => $availableWorkspaces,
                'archivedWorkspaces' => $archivedWorkspaces,
                'currentWorkspaceId' => $currentWorkspaceId,
                'currentWorkspace' => $currentWorkspace ? [
                    'id' => $currentWorkspace['id'],
                    'name' => $currentWorkspace['name'],
                    'type' => $currentWorkspace['type'],
                    'isArchived' => $currentWorkspace['isArchived'],
                ] : null,
                'pendingOwnershipTransfers' => $pendingOwnershipTransfers,
                'subscription' => $subscription && ($subscription['plan'] ?? null)
                    ? [
                        'id' => $subscription['id'],
                        'status' => $subscription['status'],
                        'isEffective' => $subscription['is_effective'] ?? false,
                        'startsAt' => $subscription['starts_at'] ?? null,
                        'endsAt' => $subscription['ends_at'] ?? null,
                        'cancelAtPeriodEnd' => $subscription['cancel_at_period_end'] ?? false,
                        'plan' => [
                            'code' => $subscription['plan']['code'],
                            'name' => $subscription['plan']['name'],
                            'tagline' => $subscription['plan']['tagline'] ?? null,
                            'level' => $subscription['plan']['level'],
                        ],
                        'businessWorkspace' => [
                            'mode' => $businessWorkspaceMode,
                            'limit' => $businessWorkspaceLimit,
                            'used' => $businessWorkspaceCount,
                            'canCreate' => $businessWorkspaceCanCreate,
                        ],
                        'features' => $entitlementSnapshot['features'] ?? [],
                        'quotas' => $entitlementSnapshot['quotas'] ?? [],
                    ]
                    : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state'),
        ];
    }
}
