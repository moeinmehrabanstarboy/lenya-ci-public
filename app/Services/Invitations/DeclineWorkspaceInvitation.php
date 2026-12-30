<?php

namespace App\Services\Invitations;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeclineWorkspaceInvitation
{
    public function __construct(
        private readonly RecordAuditEvent $auditEvents,
        private readonly CurrentTenant $currentTenant,
    ) {
    }

    public function execute(string $token, User $user): WorkspaceInvitation
    {
        return DB::transaction(function () use ($token, $user): WorkspaceInvitation {
            $tokenHash = hash('sha256', $token);
            $candidate = WorkspaceInvitation::withoutGlobalScopes()
                ->where('token_hash', $tokenHash)
                ->first();

            if (! $candidate || ! $candidate->isPending()) {
                throw ValidationException::withMessages([
                    'invitation' => 'این دعوت معتبر نیست یا مهلت آن به پایان رسیده است.',
                ]);
            }

            // Match the workspace-first lock order used by accept/archive flows.
            $workspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $candidate->tenant_id)
                ->whereKey($candidate->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($workspace->isArchived()) {
                throw ValidationException::withMessages([
                    'invitation' => 'این فضای کاری بایگانی شده و دعوت آن دیگر فعال نیست.',
                ]);
            }

            $invitation = WorkspaceInvitation::withoutGlobalScopes()
                ->whereKey($candidate->getKey())
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (
                ! $invitation
                || ! $invitation->isPending()
                || (int) $invitation->tenant_id !== (int) $workspace->tenant_id
                || (int) $invitation->workspace_id !== (int) $workspace->getKey()
            ) {
                throw ValidationException::withMessages([
                    'invitation' => 'این دعوت معتبر نیست یا مهلت آن به پایان رسیده است.',
                ]);
            }

            // Match the accept/ownership-transfer security boundary: the
            // authenticated User may be stale, so re-read the persisted account
            // under a row lock before applying the invitation response.
            $user = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($user->disabled_at !== null) {
                throw new AuthorizationException('An active account is required to decline a Workspace invitation.');
            }

            if (! hash_equals($invitation->email, mb_strtolower(trim($user->email)))) {
                throw new AuthorizationException(
                    'This invitation belongs to a different email address.'
                );
            }

            $tenant = Tenant::query()->findOrFail($invitation->tenant_id);
            $previousTenant = $this->currentTenant->get();

            // The recipient is not yet a Tenant member. Establish a temporary,
            // server-resolved Tenant context so tenant-scoped persistence can
            // safely record this one invitation action.
            $this->currentTenant->set($tenant);

            try {
                $invitation->forceFill([
                    'declined_at' => now(),
                ])->saveQuietly();

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $user,
                    'workspace.invitation.declined',
                    (int) $invitation->getKey(),
                    [
                        'email' => $invitation->email,
                        'role' => $invitation->role,
                    ],
                );

                return $invitation;
            } finally {
                $this->currentTenant->set($previousTenant);
            }
        });
    }
}
