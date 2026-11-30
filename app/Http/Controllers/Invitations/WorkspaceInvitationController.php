<?php

namespace App\Http\Controllers\Invitations;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceInvitationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $invitation = WorkspaceInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->first();

        abort_unless($invitation && $invitation->isPending(), 404);

        // The high-entropy token is the access credential for this read.
        // Bypass the active-tenant scope only for this token-bound lookup.
        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $invitation->tenant_id)
            ->whereKey($invitation->workspace_id)
            ->firstOrFail();
        $tenant = Tenant::query()->findOrFail($invitation->tenant_id);
        $inviter = $invitation->invited_by
            ? User::query()->find($invitation->invited_by)
            : null;

        $emailMatches = hash_equals(
            $invitation->email,
            mb_strtolower(trim($request->user()->email))
        );

        return Inertia::render('invitations/show', [
            'token' => $token,
            'invitation' => [
                'workspaceName' => $workspace->name,
                'tenantName' => $tenant->name,
                'inviterName' => $inviter?->name ?? 'مدیر فضای کاری',
                'email' => $invitation->email,
                'role' => $invitation->role,
                'expiresAt' => $invitation->expires_at->toIso8601String(),
            ],
            'emailMatches' => $emailMatches,
        ]);
    }

    public function accept(
        Request $request,
        string $token,
        AcceptWorkspaceInvitation $acceptInvitation,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        $invitation = $acceptInvitation->execute($token, $request->user());

        $request->session()->put('current_tenant_id', $invitation->tenant_id);
        $request->session()->regenerate();

        $currentTenant->set(
            Tenant::query()->findOrFail($invitation->tenant_id)
        );

        return to_route('dashboard')->with('status', 'workspace-invitation-accepted');
    }
}
