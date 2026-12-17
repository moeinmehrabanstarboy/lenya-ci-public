<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ShowWorkspaceBranchesController extends Controller
{
    public function __invoke(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization,
        WorkspacePermission $permissions,
        EntitlementService $entitlements
    ): Response {
        $tenant = $currentTenant->require();

        $authorization->assertCanManage(
            $workspace,
            $tenant,
            $request->user(),
            false,
            'branches.view',
        );

        $actorMembership = $workspace->users()
            ->whereKey($request->user()->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->firstOrFail();
        $isReadOnly = ! $entitlements->writableBusinessWorkspaceIds($tenant)
            ->contains((int) $workspace->getKey());
        $actorRole = (string) $actorMembership->pivot->role;
        $canManageBranches = ! $isReadOnly
            && $permissions->allows($actorRole, 'branches.manage', (int) $workspace->getKey());
        $canViewAllBranchStaff = $permissions->allows($actorRole, 'members.view', (int) $workspace->getKey())
            || $permissions->allows($actorRole, 'branches.manage', (int) $workspace->getKey());
        $organizationManager = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $request->user()->getKey())
            ->where('role', 'organization_manager')
            ->where('status', 'active')
            ->exists();
        $staffBranchIds = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $request->user()->getKey())
            ->where('status', 'active')
            ->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $organization = $workspace->organization;

        abort_unless($organization, 422, 'Workspace has no organization.');

        $businessType = (string) $organization->business_type;
        $modulePermission = match (true) {
            in_array($businessType, ['retail', 'store', 'shop', 'market'], true) => 'store.view',
            in_array($businessType, ['restaurant', 'cafe'], true) => 'restaurant.view',
            in_array($businessType, ['gaming', 'gaming_center', 'game_net', 'game-net', 'گیم نت', 'گیم‌نت'], true) => 'gaming.view',
            in_array($businessType, ['hotel', 'hospitality', 'accommodation', 'lodging', 'guest_house', 'guesthouse', 'resort', 'hotel_guesthouse', 'هتل', 'اقامتگاه', 'هتل و اقامتگاه'], true) => 'hospitality.view',
            default => 'operations.view',
        };
        $canViewWorkspaceOperations = $permissions->allows($actorRole, $modulePermission, (int) $workspace->getKey());
        $canViewWorkspaceTransfers = $permissions->allows($actorRole, 'operations.view', (int) $workspace->getKey());

        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'in:active,inactive'],
            'per_page' => ['sometimes', 'integer', 'in:15,30,50'],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;
        $perPage = (int) ($filters['per_page'] ?? 15);

        $branches = $workspace->branches()
            ->where('tenant_id', $tenant->getKey())
            ->where('organization_id', $organization->getKey())
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($nested) use ($search): void {
                    $nested->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%')
                        ->orWhere('city', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        $branches->getCollection()->transform(function ($branch) use (
            $canViewAllBranchStaff,
            $organizationManager,
            $staffBranchIds,
            $canViewWorkspaceOperations,
            $canViewWorkspaceTransfers,
        ) {
            $hasBranchAssignment = in_array((int) $branch->getKey(), $staffBranchIds, true);
            $hasBranchAccess = $organizationManager || $hasBranchAssignment;

            $branch->setAttribute(
                'can_view_staff',
                $canViewAllBranchStaff || $hasBranchAccess,
            );
            $branch->setAttribute(
                'can_view_transfers',
                $canViewWorkspaceTransfers || $hasBranchAccess,
            );
            $branch->setAttribute(
                'can_view_operations',
                $canViewWorkspaceOperations || $hasBranchAccess,
            );

            return $branch;
        });

        return Inertia::render('workspaces/branches/index', [
            'workspace' => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'organization' => $organization->name,
            ],
            'branches' => $branches,
            'activeBranchCount' => $workspace->branches()
                ->where('tenant_id', $tenant->getKey())
                ->where('organization_id', $organization->getKey())
                ->where('status', 'active')
                ->count(),
            'branchQuota' => $entitlements->workspaceBranchQuota($tenant, $workspace),
            'canManageBranches' => $canManageBranches,
            'isReadOnly' => $isReadOnly,
            'replacementBranches' => $workspace->branches()
                ->where('tenant_id', $tenant->getKey())
                ->where('organization_id', $organization->getKey())
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'filters' => [
                'search' => $search,
                'status' => $status ?? 'all',
                'per_page' => $perPage,
            ],
        ]);
    }
}
