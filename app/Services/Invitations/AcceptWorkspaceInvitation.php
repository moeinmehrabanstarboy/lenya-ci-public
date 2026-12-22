<?php

namespace App\Services\Invitations;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcceptWorkspaceInvitation
{
    public function __construct(
        private readonly RecordAuditEvent $auditEvents,
        private readonly EntitlementService $entitlements,
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $workspacePermissions,
    ) {}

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

            // Serialize account and Tenant membership state before acquiring
            // Workspace/invitation locks. Ownership transfer uses the same
            // account -> Tenant membership -> Workspace lock order.
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot accept Workspace invitations.');
            }

            if (! hash_equals(
                mb_strtolower(trim((string) $candidate->email)),
                mb_strtolower(trim((string) $lockedUser->email)),
            )) {
                throw new AuthorizationException('This invitation belongs to a different email address.');
            }

            $tenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('user_id', $lockedUser->getKey())
                ->lockForUpdate()
                ->first();

            if ($tenantMembership !== null && $tenantMembership->status !== 'active') {
                throw ValidationException::withMessages([
                    'invitation' => 'عضویت این حساب در Tenant معلق است؛ ابتدا مالک Tenant باید آن را جداگانه فعال کند.',
                ]);
            }

            // Lock Workspace before the invitation row so archive/revoke and
            // accept operations serialize on the same parent record.
            $workspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $candidate->tenant_id)
                ->whereKey($candidate->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($workspace->isArchived()) {
                throw ValidationException::withMessages([
                    'invitation' => 'این فضای کاری بایگانی شده و پذیرش دعوت در آن امکان‌پذیر نیست.',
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

            $existingMembership = DB::table('workspace_user')
                ->where('tenant_id', $invitation->tenant_id)
                ->where('workspace_id', $invitation->workspace_id)
                ->where('user_id', $lockedUser->getKey())
                ->lockForUpdate()
                ->first();

            if ($existingMembership?->status === 'active') {
                throw ValidationException::withMessages([
                    'invitation' => 'این حساب از قبل عضو فعال فضای کاری است.',
                ]);
            }

            $tenant = Tenant::query()->findOrFail($invitation->tenant_id);
            // insertOrIgnore must never silently preserve an inactive Tenant
            // membership: that state requires a separate owner-approved action.
            $previousTenant = $this->currentTenant->get();

            // Invitation acceptance is the deliberate cross-Tenant entry point.
            // Resolve entitlements and audit data in the invitation owner's context,
            // then restore the caller's context when the operation completes.
            $this->currentTenant->set($tenant);

            try {
                // A pending invitation cannot increase membership in a read-only workspace.
                // The invitation remains pending until the workspace becomes writable again.
                if (
                    ! in_array($invitation->role, ['member', 'manager', 'admin'], true)
                    && ! $this->workspacePermissions->isAssignableRole($workspace, $tenant, $invitation->role)
                ) {
                    throw ValidationException::withMessages([
                        'invitation' => 'نقش دعوت‌نامه دیگر معتبر نیست؛ با مالک فضای کاری تماس بگیرید.',
                    ]);
                }

                $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
                $this->entitlements->assertCanAddWorkspaceMember($tenant, $workspace);

                $timestamp = now();

                DB::table('tenant_user')->insertOrIgnore([
                    'tenant_id' => $invitation->tenant_id,
                    'user_id' => $lockedUser->getKey(),
                    'role' => 'member',
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                if ($existingMembership) {
                    DB::table('workspace_user')
                        ->where('id', $existingMembership->id)
                        ->update([
                            'role' => $invitation->role,
                            'status' => 'active',
                            'updated_at' => $timestamp,
                        ]);

                    $this->auditEvents->execute(
                        Tenant::query()->findOrFail($invitation->tenant_id),
                        $workspace,
                        $lockedUser,
                        'workspace.member.reactivated',
                        (int) $user->getKey(),
                        [
                            'before' => [
                                'role' => $existingMembership->role,
                                'status' => $existingMembership->status,
                            ],
                            'after' => [
                                'role' => $invitation->role,
                                'status' => 'active',
                            ],
                        ],
                    );
                } else {
                    DB::table('workspace_user')->insert([
                        'tenant_id' => $invitation->tenant_id,
                        'workspace_id' => $invitation->workspace_id,
                        'user_id' => $lockedUser->getKey(),
                        'role' => $invitation->role,
                        'status' => 'active',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);
                }

                $invitation->forceFill([
                    'accepted_at' => $timestamp,
                    'accepted_by' => $lockedUser->getKey(),
                ])->saveQuietly();

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $lockedUser,
                    'workspace.invitation.accepted',
                    (int) $invitation->getKey(),
                    ['role' => $invitation->role],
                );

                return $invitation;
            } finally {
                $this->currentTenant->set($previousTenant);
            }
        });
    }
}
