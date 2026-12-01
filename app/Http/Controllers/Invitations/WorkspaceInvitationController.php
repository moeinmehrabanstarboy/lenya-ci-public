<?php

namespace App\Http\Controllers\Invitations;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\DeclineWorkspaceInvitation;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceInvitationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $invitation = WorkspaceInvitation::withoutGlobalScopes()
            ->where('token_hash', hash('sha256', $token))
            ->first();

        abort_unless($invitation && $invitation->isPending(), 404);

        $emailMatches = hash_equals(
            $invitation->email,
            mb_strtolower(trim($request->user()->email))
        );

        // Only the intended email account receives workspace and inviter details.
        // The high-entropy token alone is not enough to disclose Tenant metadata.
        $workspace = $emailMatches
            ? Workspace::withoutGlobalScopes()
                ->where('tenant_id', $invitation->tenant_id)
                ->whereKey($invitation->workspace_id)
                ->firstOrFail()
            : null;
        $tenant = $emailMatches
            ? Tenant::query()->findOrFail($invitation->tenant_id)
            : null;
        $inviter = $emailMatches && $invitation->invited_by
            ? User::query()->find($invitation->invited_by)
            : null;

        return Inertia::render('invitations/show', [
            'token' => $token,
            'invitation' => [
                'workspaceName' => $workspace?->name ?? 'فضای کاری دعوتی',
                'tenantName' => $tenant?->name ?? 'فضای حساب دعوتی',
                'inviterName' => $inviter?->name ?? 'مدیر فضای کاری',
                'email' => $emailMatches ? $invitation->email : '***',
                'role' => $invitation->role,
                'expiresAt' => $invitation->expires_at->toIso8601String(),
            ],
            'emailMatches' => $emailMatches,
        ]);
    }

    public function decline(
        Request $request,
        string $token,
        DeclineWorkspaceInvitation $declineInvitation,
    ): RedirectResponse {
        $declineInvitation->execute($token, $request->user());

        return to_route('dashboard')->with('status', 'workspace-invitation-declined');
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
