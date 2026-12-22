<?php

namespace App\Services\Invitations;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateWorkspaceInvitation
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
        private readonly WorkspacePermission $workspacePermissions,
    ) {}

    /**
     * @return array{invitation: WorkspaceInvitation, acceptanceUrl: string}
     */
    public function execute(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        string $email,
        string $role,
    ): array {
        $email = Str::lower(trim($email));

        if ($email === Str::lower(trim($actor->email))) {
            throw ValidationException::withMessages([
                'email' => 'نمی‌توانید خودتان را به فضای کاری دعوت کنید.',
            ]);
        }

        [$invitation, $token] = DB::transaction(function () use (
            $workspace,
            $tenant,
            $actor,
            $email,
            $role,
        ): array {
            $lockedWorkspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $this->authorization->assertCanAddMember($lockedWorkspace, $tenant);

            if (
                $role === 'owner'
                || (
                    ! in_array($role, ['member', 'manager', 'admin'], true)
                    && ! $this->workspacePermissions->isAssignableRole($lockedWorkspace, $tenant, $role)
                )
            ) {
                throw ValidationException::withMessages([
                    'role' => 'نقش انتخاب‌شده برای دعوت معتبر نیست.',
                ]);
            }
            $actorMembership = $lockedWorkspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->firstOrFail();

            $this->assertCanDelegateRole($tenant, $lockedWorkspace, (string) $actorMembership->pivot->role, $role);

            if ($role === 'admin' && $actorMembership->pivot->role !== 'owner') {
                throw new AuthorizationException('Only the workspace owner can invite an admin.');
            }

            $existingUser = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first();

            if ($existingUser?->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'email' => 'حساب غیرفعال را نمی‌توان به فضای کاری دعوت کرد.',
                ]);
            }

            if ($existingUser) {
                $existingTenantMembership = DB::table('tenant_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('user_id', $existingUser->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($existingTenantMembership && $existingTenantMembership->status !== 'active') {
                    throw ValidationException::withMessages([
                        'email' => 'ابتدا مالک حساب باید عضویت Tenant این کاربر را فعال کند؛ دعوت فضای کاری به‌تنهایی دسترسی Tenant را بازنمی‌گرداند.',
                    ]);
                }
            }

            if (
                $existingUser
                && $lockedWorkspace->users()
                    ->whereKey($existingUser->getKey())
                    ->wherePivot('tenant_id', $tenant->getKey())
                    ->wherePivot('status', 'active')
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'email' => 'این کاربر از قبل عضو این فضای کاری است.',
                ]);
            }

            $pendingInvitation = WorkspaceInvitation::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('email', $email)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->whereNull('declined_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->exists();

            if ($pendingInvitation) {
                throw ValidationException::withMessages([
                    'email' => 'برای این ایمیل دعوت فعال وجود دارد.',
                ]);
            }

            $token = Str::random(64);
            $expiresAt = now()->addHours(72);
            $invitation = WorkspaceInvitation::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'email' => $email,
                'role' => $role,
                'token_hash' => hash('sha256', $token),
                'invited_by' => $actor->getKey(),
                'expires_at' => $expiresAt,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.invitation.created',
                (int) $invitation->getKey(),
                [
                    'email' => $email,
                    'role' => $role,
                    'expires_at' => $expiresAt->toDateTimeString(),
                ],
            );

            return [$invitation, $token];
        });

        $acceptanceUrl = route('invitations.show', ['token' => $token]);

        try {
            Notification::route('mail', $email)->notify(
                new WorkspaceInvitationNotification(
                    $invitation->workspace()->firstOrFail(),
                    $actor->name,
                    $role,
                    $acceptanceUrl,
                    $invitation->expires_at->toDateTimeString(),
                )
            );
        } catch (Throwable $exception) {
            DB::transaction(function () use ($invitation, $workspace, $tenant, $actor): void {
                $failedInvitation = WorkspaceInvitation::query()
                    ->whereKey($invitation->getKey())
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $failedInvitation->forceFill(['revoked_at' => now()])->save();

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $actor,
                    'workspace.invitation.delivery_failed',
                    (int) $failedInvitation->getKey(),
                    [
                        'email' => $failedInvitation->email,
                        'role' => $failedInvitation->role,
                    ],
                );
            });

            throw $exception;
        }

        return [
            'invitation' => $invitation,
            'acceptanceUrl' => $acceptanceUrl,
        ];
    }
    private function assertCanDelegateRole(
        Tenant $tenant,
        Workspace $workspace,
        string $actorRole,
        string $targetRole,
    ): void {
        if ($actorRole === 'owner') {
            return;
        }

        $tenantId = (int) $tenant->getKey();
        $workspaceId = (int) $workspace->getKey();

        if (! in_array($targetRole, ['owner', 'member', 'manager', 'admin'], true)) {
            $roleRecord = DB::table('workspace_roles')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('role_key', $targetRole)
                ->lockForUpdate()
                ->first(['id', 'permissions']);

            if ($roleRecord === null) {
                throw ValidationException::withMessages([
                    'role' => 'نقش سفارشی انتخاب‌شده دیگر در این فضای کاری موجود نیست.',
                ]);
            }

            $targetPermissions = $this->workspacePermissions
                ->permissionsFromLockedCustomRole($roleRecord);
        } else {
            $targetPermissions = $this->workspacePermissions->permissionsFor(
                $targetRole,
                $workspaceId,
                $tenantId,
            );
        }

        $actorPermissions = $this->workspacePermissions->permissionsFor(
            $actorRole,
            $workspaceId,
            $tenantId,
        );
        $notDelegable = array_values(array_diff($targetPermissions, $actorPermissions));

        if ($notDelegable !== []) {
            throw new AuthorizationException('نمی‌توانید نقشی را دعوت کنید که مجوزهای آن از نقش فعلی شما بیشتر است.');
        }
    }
}
