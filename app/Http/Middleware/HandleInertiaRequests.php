<?php

namespace App\Http\Middleware;

use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Http\Request;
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
        $tenant = $user ? app(CurrentTenant::class)->get() : null;

        $tenants = $user
            ? $user->tenants()->get(['tenants.id', 'tenants.name'])
                ->map(fn ($item) => [
                    'id' => $item->id,
                    'name' => $item->name,
                ])->values()
            : [];

        $workspaces = $tenant
            ? $user->workspaces()
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('status', 'active')
                ->orderBy('workspaces.id')
                ->with(['organization:id,workspace_id,name,business_type'])
                ->withCount('branches')
                ->get(['workspaces.id', 'workspaces.tenant_id', 'workspaces.type', 'workspaces.name', 'workspaces.slug', 'workspaces.archived_at'])
                ->map(fn ($workspace) => [
                    'id' => $workspace->id,
                    'type' => $workspace->type,
                    'role' => $workspace->pivot->role,
                    'name' => $workspace->name,
                    'slug' => $workspace->slug,
                    'archivedAt' => $workspace->archived_at?->toIso8601String(),
                    'branches_count' => $workspace->branches_count,
                    'organization' => $workspace->organization
                        ? [
                            'name' => $workspace->organization->name,
                            'business_type' => $workspace->organization->business_type,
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

        $personalFinanceEnabled = ($entitlementSnapshot['features'][EntitlementService::FEATURE_PERSONAL_FINANCE]['enabled'] ?? false) === true;
        $permissions = app(WorkspacePermission::class);

        $workspaces = collect($workspaces)
            ->map(function (array $workspace) use (
                $writableBusinessWorkspaceIds,
                $personalFinanceEnabled,
                $permissions,
            ): array {
                $isBusiness = $workspace['type'] === 'business';
                $isArchived = $workspace['archivedAt'] !== null;
                $isReadOnly = $isBusiness
                    && (
                        $isArchived
                        || ! $writableBusinessWorkspaceIds->contains((int) $workspace['id'])
                    );
                $isWorkspaceManager = $isBusiness
                    && ! $isArchived
                    && $permissions->allows($workspace['role'], 'workspace.manage');
                $canManageFinanceRole = $permissions->allows($workspace['role'], 'finance.manage');

                $workspace['isArchived'] = $isArchived;
                $workspace['canRestore'] = $isArchived
                    && $workspace['role'] === 'owner'
                    && $writableBusinessWorkspaceIds->contains((int) $workspace['id']);
                $workspace['isReadOnly'] = $isReadOnly;
                $workspace['canViewWorkspaceSettings'] = $isWorkspaceManager;
                $workspace['canViewBranches'] = $isWorkspaceManager;
                $workspace['canViewMembers'] = $isWorkspaceManager;
                $workspace['canViewFinancialAccounts'] = ! $isArchived
                    && $canManageFinanceRole
                    && ($isBusiness || $personalFinanceEnabled);
                $workspace['canManageWorkspaceSettings'] = $isWorkspaceManager && ! $isReadOnly;
                $workspace['canManageBranches'] = $isWorkspaceManager && ! $isReadOnly;
                $workspace['canManageMembers'] = $isWorkspaceManager && ! $isArchived;
                $workspace['canInviteMembers'] = $isWorkspaceManager && ! $isReadOnly;
                $workspace['canManageFinancialAccounts'] = ! $isArchived
                    && $canManageFinanceRole
                    && ($isBusiness ? ! $isReadOnly : $personalFinanceEnabled);
                $workspace['canReadOperations'] = $isBusiness
                    && ! $isArchived
                    && $permissions->allows($workspace['role'], 'operations.view');
                $workspace['canWriteOperations'] = $isBusiness
                    && ! $isArchived
                    && $permissions->allows($workspace['role'], 'operations.manage')
                    && ! $isReadOnly;

                $businessType = $workspace['organization']['business_type'] ?? null;
                $isRestaurant = $isBusiness && in_array($businessType, ['restaurant', 'cafe'], true);
                $isStore = $isBusiness && in_array($businessType, ['retail', 'store', 'shop'], true);
                $isGaming = $isBusiness && in_array($businessType, ['gaming', 'gaming_center', 'game_net', 'game-net', 'گیم نت', 'گیم‌نت'], true);

                $workspace['canReadRestaurant'] = ! $isArchived
                    && $isRestaurant
                    && $permissions->allows($workspace['role'], 'restaurant.view');
                $workspace['canWriteRestaurant'] = ! $isArchived
                    && $isRestaurant
                    && $permissions->allows($workspace['role'], 'restaurant.manage')
                    && ! $isReadOnly;
                $workspace['canReadStore'] = ! $isArchived
                    && $isStore
                    && $permissions->allows($workspace['role'], 'operations.view');
                $workspace['canAccessStore'] = $workspace['canReadStore'];
                $workspace['canWriteStore'] = ! $isArchived
                    && $isStore
                    && $permissions->allows($workspace['role'], 'operations.manage')
                    && ! $isReadOnly;
                $workspace['canReadGaming'] = ! $isArchived
                    && $isGaming
                    && $permissions->allows($workspace['role'], 'gaming.view');
                $workspace['canWriteGaming'] = ! $isArchived
                    && $isGaming
                    && $permissions->allows($workspace['role'], 'gaming.manage')
                    && ! $isReadOnly;
                $workspace['canViewReports'] = ! $isArchived
                    && $permissions->allows($workspace['role'], 'reports.view');

                return $workspace;
            })
            ->values();

        $availableWorkspaceIds = $workspaces->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $currentWorkspaceId = $request->session()->get('current_workspace_id');

        if (! $tenant || $availableWorkspaceIds === []) {
            $request->session()->forget('current_workspace_id');
            $currentWorkspaceId = null;
        } elseif (! in_array((int) $currentWorkspaceId, $availableWorkspaceIds, true)) {
            $defaultWorkspace = $workspaces->firstWhere('type', 'personal')
                ?? $workspaces->first();
            $currentWorkspaceId = (int) $defaultWorkspace['id'];
            $request->session()->put('current_workspace_id', $currentWorkspaceId);
        } else {
            $currentWorkspaceId = (int) $currentWorkspaceId;
        }

        $currentWorkspace = $currentWorkspaceId === null
            ? null
            : $workspaces->firstWhere('id', $currentWorkspaceId);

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

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => ['user' => $user],
            'tenancy' => [
                'currentTenant' => $tenant
                    ? ['id' => $tenant->id, 'name' => $tenant->name]
                    : null,
                'tenants' => $tenants,
                'workspaces' => $workspaces,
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
