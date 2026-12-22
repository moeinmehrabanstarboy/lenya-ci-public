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

            // Lock in the same order used by create, revoke, and archive:
            // Workspace first, then its invitation row.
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

            // Lock and reload the identity so a concurrent account-disable
            // operation cannot race invitation acceptance using a stale model.
            $user = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! hash_equals($invitation->email, mb_strtolower(trim($user->email)))) {
                throw new AuthorizationException(
                    'This invitation belongs to a different email address.'
                );
            }

            if ($user->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot accept Workspace invitations.');
            }

            $existingMembership = DB::table('workspace_user')
                ->where('tenant_id', $invitation->tenant_id)
                ->where('workspace_id', $invitation->workspace_id)
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if ($existingMembership?->status === 'active') {
                throw ValidationException::withMessages([
                    'invitation' => 'این حساب از قبل عضو فعال فضای کاری است.',
                ]);
            }

            $tenant = Tenant::query()->findOrFail($invitation->tenant_id);
            $previousTenant = $this->currentTenant->get();

            // Invitation acceptance is the deliberate cross-Tenant entry point.
            // Resolve entitlements and audit data in the invitation owner's context,
            // then restore the caller's context when the operation completes.
            $this->currentTenant->set($tenant);

            try {
                // A pending invitation cannot increase membership in a read-only workspace.
                // The invitation remains pending until the workspace becomes writable again.
                if (
                    $invitation->role === 'owner'
                    || (
                        ! in_array($invitation->role, ['member', 'manager', 'admin'], true)
                        && ! $this->workspacePermissions->isAssignableRole($workspace, $tenant, $invitation->role)
                    )
                ) {
                    throw ValidationException::withMessages([
                        'invitation' => 'نقش دعوت‌نامه دیگر معتبر نیست؛ با مالک فضای کاری تماس بگیرید.',
                    ]);
                }

                $this->assertInviterCanStillDelegate($invitation, $workspace, $tenant);

                $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
                $this->entitlements->assertCanAddWorkspaceMember($tenant, $workspace);

                // A Workspace invitation may create a new Tenant membership, but
                // it must not silently reactivate an explicitly suspended Tenant
                // membership. Tenant suspension is a separate authority boundary.
                $tenantMembership = DB::table('tenant_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('user_id', $user->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($tenantMembership && $tenantMembership->status !== 'active') {
                    throw ValidationException::withMessages([
                        'invitation' => 'عضویت حساب شما در این فضای حساب غیرفعال است؛ ابتدا مدیر حساب باید دسترسی Tenant را دوباره فعال کند.',
                    ]);
                }

                $timestamp = now();

                if (! $tenantMembership) {
                    DB::table('tenant_user')->insert([
                        'tenant_id' => $invitation->tenant_id,
                        'user_id' => $user->getKey(),
                        'role' => 'member',
                        'status' => 'active',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);
                }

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
                        $user,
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
                        'user_id' => $user->getKey(),
                        'role' => $invitation->role,
                        'status' => 'active',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);
                }

                $invitation->forceFill([
                    'accepted_at' => $timestamp,
                    'accepted_by' => $user->getKey(),
                ])->saveQuietly();

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $user,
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

    /**
     * Revalidate the original inviter at acceptance time so an old pending
     * invitation cannot be used after its creator lost the required authority.
     */
    private function assertInviterCanStillDelegate(
        WorkspaceInvitation $invitation,
        Workspace $workspace,
        Tenant $tenant,
    ): void {
        if ($invitation->role === 'owner' || ! $invitation->invited_by) {
            throw new AuthorizationException('این دعوت‌کننده مجاز به واگذاری نقش مالک نیست.');
        }

        $inviter = User::query()
            ->whereKey($invitation->invited_by)
            ->lockForUpdate()
            ->first();

        if (! $inviter || $inviter->disabled_at !== null) {
            throw new AuthorizationException('حساب دعوت‌کننده دیگر فعال نیست.');
        }

        $tenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $inviter->getKey())
            ->where('status', 'active')
            ->lockForUpdate()
            ->first(['user_id']);

        $workspaceMembership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $inviter->getKey())
            ->where('status', 'active')
            ->lockForUpdate()
            ->first(['role']);

        if (! $tenantMembership || ! $workspaceMembership) {
            throw new AuthorizationException('عضویت دعوت‌کننده دیگر فعال نیست.');
        }

        $inviterRole = (string) $workspaceMembership->role;

        if (! in_array($inviterRole, ['owner', 'admin'], true)) {
            throw new AuthorizationException('نقش فعلی دعوت‌کننده اجازه صدور این دعوت را نمی‌دهد.');
        }

        if ($invitation->role === 'admin' && $inviterRole !== 'owner') {
            throw new AuthorizationException('فقط مالک فعلی می‌تواند نقش مدیر ارشد را واگذار کند.');
        }

        if ($inviterRole === 'owner') {
            return;
        }

        $targetRole = (string) $invitation->role;

        if (! in_array($targetRole, ['member', 'manager', 'admin'], true)) {
            $roleRecord = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('role_key', $targetRole)
                ->lockForUpdate()
                ->first(['id', 'permissions']);

            if ($roleRecord === null) {
                throw ValidationException::withMessages([
                    'invitation' => 'نقش سفارشی دعوت‌نامه دیگر در این فضای کاری موجود نیست.',
                ]);
            }

            $targetPermissions = $this->workspacePermissions
                ->permissionsFromLockedCustomRole($roleRecord);
        } else {
            $targetPermissions = $this->workspacePermissions->permissionsFor(
                $targetRole,
                (int) $workspace->getKey(),
                (int) $tenant->getKey(),
            );
        }

        $inviterPermissions = $this->workspacePermissions->permissionsFor(
            $inviterRole,
            (int) $workspace->getKey(),
            (int) $tenant->getKey(),
        );
        $notDelegable = array_values(array_diff($targetPermissions, $inviterPermissions));

        if ($notDelegable !== []) {
            throw new AuthorizationException('مجوزهای نقش دعوت‌شده از اختیارات فعلی دعوت‌کننده بیشتر است.');
        }
    }

}
