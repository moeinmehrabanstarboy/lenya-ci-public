<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BranchMembersController extends Controller
{
    private const ROLES = [
        'organization_manager',
        'branch_manager',
        'supervisor',
        'employee',
        'viewer',
    ];

    public function index(
        Request $request,
        Branch $branch,
        ManageBranchMembers $members,
        CurrentTenant $currentTenant,
    ): Response {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'in:active,inactive,all'],
        ]);

        $tenant = $currentTenant->require();
        $workspace = $branch->workspace;

        abort_unless($workspace, 404);

        $listedMembers = $members->listing($branch, $request->user(), [
            ...$filters,
            'status' => $filters['status'] ?? 'active',
        ]);
        $capabilities = $members->managementCapabilities($branch, $request->user());
        $availableMembers = $capabilities['canManage']
            ? $members->availableMembers($branch, $request->user())
            : collect();

        $availableBranches = ! $capabilities['canManage']
            ? collect()
            : $workspace->branches()
                ->where('tenant_id', $tenant->getKey())
                ->where('organization_id', $branch->organization_id)
                ->where('status', 'active')
                ->when(
                    ! $capabilities['canTransferAcrossBranches'],
                    fn ($query) => $query->whereIn('id', $capabilities['manageableBranchIds']),
                )
                ->whereKeyNot($branch->getKey())
                ->orderBy('name')
                ->get(['id', 'name']);

        return Inertia::render('workspaces/branches/members/index', [
            'branch' => [
                ...$branch->only(['id', 'name', 'code', 'is_main']),
                'workspace_id' => (int) $workspace->getKey(),
            ],
            'members' => $listedMembers,
            'availableMembers' => $availableMembers,
            'availableBranches' => $availableBranches,
            'canManage' => $capabilities['canManage'],
            'canAssignElevatedRoles' => $capabilities['canAssignElevatedRoles'],
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? 'active',
            ],
        ]);
    }

    public function store(Request $request, Branch $branch, ManageBranchMembers $members): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'role' => ['required', 'string', 'in:'.implode(',', self::ROLES)],
        ]);

        $members->add(
            $branch,
            $request->user(),
            (int) $validated['user_id'],
            $validated['role'],
        );

        return back()->with('status', 'branch-member-added');
    }

    public function update(
        Request $request,
        Branch $branch,
        User $member,
        ManageBranchMembers $members,
    ): RedirectResponse {
        $validated = $request->validate([
            'role' => ['required', 'string', 'in:'.implode(',', self::ROLES)],
            'status' => ['required', 'string', 'in:active,inactive'],
        ]);

        $members->update(
            $branch,
            $request->user(),
            $member,
            $validated['role'],
            $validated['status'],
        );

        return back()->with('status', 'branch-member-updated');
    }

    public function destroy(
        Request $request,
        Branch $branch,
        User $member,
        ManageBranchMembers $members,
    ): RedirectResponse {
        $members->remove($branch, $request->user(), $member);

        return back()->with('status', 'branch-member-deactivated');
    }

    public function makeDefault(
        Request $request,
        Branch $branch,
        User $member,
        ManageBranchMembers $members,
    ): RedirectResponse {
        $members->makeDefault($branch, $request->user(), $member);

        return back()->with('status', 'branch-member-default-updated');
    }

    public function transfer(
        Request $request,
        Branch $branch,
        User $member,
        ManageBranchMembers $members,
    ): RedirectResponse {
        $validated = $request->validate([
            'destination_branch_id' => ['required', 'integer', 'min:1'],
        ]);

        $members->transfer(
            $branch,
            $request->user(),
            $member,
            (int) $validated['destination_branch_id'],
        );

        return back()->with('status', 'branch-member-transferred');
    }
}
