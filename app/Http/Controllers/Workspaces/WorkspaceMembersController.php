<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Invitations\RevokeWorkspaceInvitation;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceMembersController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization
    ): Response {
        $tenant = $currentTenant->require();
        $authorization->assertCanManage($workspace, $tenant, $request->user());

        return Inertia::render('workspaces/members/index', [
            'workspace' => $workspace->only(['id', 'name']),
            'members' => $workspace->users()
                ->orderBy('users.name')
                ->get(['users.id', 'users.name', 'users.email'])
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->pivot->role,
                    'status' => $user->pivot->status,
                ]),
            'invitations' => WorkspaceInvitation::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->orderBy('expires_at')
                ->get(['id', 'email', 'role', 'expires_at'])
                ->map(fn (WorkspaceInvitation $invitation) => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'role' => $invitation->role,
                    'expiresAt' => $invitation->expires_at->toIso8601String(),
                ]),
        ]);
    }

    public function store(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        CreateWorkspaceInvitation $invitations
    ): RedirectResponse {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(['member', 'manager'])],
        ]);

        $invitations->execute(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $validated['email'],
            $validated['role']
        );

        return back()->with('status', 'workspace-invitation-sent');
    }

    public function revokeInvitation(
        Request $request,
        Workspace $workspace,
        WorkspaceInvitation $invitation,
        CurrentTenant $currentTenant,
        RevokeWorkspaceInvitation $revokeInvitation
    ): RedirectResponse {
        $revokeInvitation->execute(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $invitation
        );

        return back()->with('status', 'workspace-invitation-revoked');
    }

    public function update(
        Request $request,
        Workspace $workspace,
        User $user,
        CurrentTenant $currentTenant,
        ManageWorkspaceMembers $members
    ): RedirectResponse {
        $validated = $request->validate([
            'role' => ['required', Rule::in(['member', 'manager'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $members->update(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $user,
            $validated['role'],
            $validated['status']
        );

        return back()->with('status', 'workspace-member-updated');
    }

    public function destroy(
        Request $request,
        Workspace $workspace,
        User $user,
        CurrentTenant $currentTenant,
        ManageWorkspaceMembers $members
    ): RedirectResponse {
        $members->remove(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $user
        );

        return back()->with('status', 'workspace-member-removed');
    }
}
