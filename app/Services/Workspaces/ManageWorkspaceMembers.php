<?php

namespace App\Services\Workspaces;

use App\Models\BranchMembership;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManageWorkspaceMembers
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
        private readonly WorkspacePermission $workspacePermissions,
    ) {}

    public function add(Workspace $workspace, Tenant $tenant, User $actor, string $email, string $role): void
    {
        DB::transaction(function () use ($workspace, $tenant, $actor, $email, $role): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->assertRole($lockedWorkspace, $tenant, $role);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $this->assertActorStillCanManage($lockedWorkspace, $tenant, $actor);
            $actorMembership = $this->membership($lockedWorkspace, $tenant, $actor);

            if ($role === 'admin' && $actorMembership?->role !== 'owner') {
                throw new AuthorizationException('Only the workspace owner can grant the admin role.');
            }

            $normalizedEmail = Str::lower(trim($email));
            $member = $tenant->users()
                ->whereRaw('LOWER(users.email) = ?', [$normalizedEmail])
                ->lockForUpdate()
                ->first();

            if (! $member) {
                throw ValidationException::withMessages([
                    'email' => 'این کاربر عضو فضای حساب فعال نیست.',
                ]);
            }

            $tenantMembershipActive = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $member->getKey())
                ->where('status', 'active')
                ->exists();

            if (! $tenantMembershipActive) {
                throw ValidationException::withMessages([
                    'email' => 'کاربر باید عضویت فعال در Tenant داشته باشد.',
                ]);
            }

            if ($member->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'email' => 'A disabled account cannot be added to an active Workspace membership.',
                ]);
            }

            $existingMembership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $member->getKey())
                ->lockForUpdate()
                ->first();

            if ($existingMembership?->status === 'active') {
                throw ValidationException::withMessages([
                    'email' => 'این کاربر از قبل عضو فعال این فضای کاری است.',
                ]);
            }

            app(\App\Services\Subscriptions\EntitlementService::class)
                ->assertCanAddWorkspaceMember($tenant, $lockedWorkspace);

            if ($existingMembership) {
                DB::table('workspace_user')
                    ->where('id', $existingMembership->id)
                    ->update([
                        'role' => $role,
                        'status' => 'active',
                        'updated_at' => now(),
                    ]);

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'workspace.member.reactivated',
                    (int) $member->getKey(),
                    [
                        'before' => [
                            'role' => $existingMembership->role,
                            'status' => $existingMembership->status,
                        ],
                        'after' => [
                            'role' => $role,
                            'status' => 'active',
                        ],
                    ],
                );

                return;
            }

            $lockedWorkspace->users()->attach($member->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role' => $role,
                'status' => 'active',
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.member.added',
                (int) $member->getKey(),
                ['role' => $role, 'status' => 'active'],
            );
        });
    }

    public function update(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        User $member,
        string $role,
        string $status,
    ): void {
        $this->assertStatus($status);

        DB::transaction(function () use ($workspace, $tenant, $actor, $member, $role, $status): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $member = User::query()
                ->whereKey($member->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $this->assertRole($lockedWorkspace, $tenant, $role);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, false, 'members.manage');
            $this->assertActorStillCanManage($lockedWorkspace, $tenant, $actor);
            $actorMembership = $this->membership($lockedWorkspace, $tenant, $actor);
            $membership = $this->membership($lockedWorkspace, $tenant, $member);

            abort_unless($membership && $actorMembership, 404);

            if (
                ($membership->role === 'admin' || $role === 'admin')
                && $actorMembership->role !== 'owner'
            ) {
                throw new AuthorizationException('Only the workspace owner can grant or manage the admin role.');
            }

            if ($membership->role === 'owner') {
                throw ValidationException::withMessages([
                    'role' => 'نقش و وضعیت مالک فضای کاری قابل تغییر نیست.',
                ]);
            }

            $before = [
                'role' => $membership->role,
                'status' => $membership->status,
            ];
            $after = [
                'role' => $role,
                'status' => $status,
            ];

            if ($before === $after) {
                return;
            }

            $currentPermissions = $this->workspacePermissions->permissionsFor($membership->role, (int) $lockedWorkspace->getKey());
            $requestedPermissions = $this->workspacePermissions->permissionsFor($role, (int) $lockedWorkspace->getKey());
            $grantsAdditionalPermissions = array_diff($requestedPermissions, $currentPermissions) !== [];
            $tenantMembershipActive = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $member->getKey())
                ->where('status', 'active')
                ->exists();

            if (! $tenantMembershipActive && ($status === 'active' || $grantsAdditionalPermissions)) {
                throw new AuthorizationException('An inactive Tenant member cannot receive active Workspace membership or additional permissions.');
            }

            if (
                $member->disabled_at !== null
                && (
                    $grantsAdditionalPermissions
                    || ($status === 'active' && $membership->status !== 'active')
                )
            ) {
                throw ValidationException::withMessages([
                    'status' => 'A disabled account cannot receive active membership or additional Workspace permissions.',
                ]);
            }

            // Downgrades and deactivations stay available in read-only workspaces.
            // Activations or permission grants require an eligible writable workspace.
            $requiresWriteEntitlement = $grantsAdditionalPermissions
                || ($status === 'active' && $membership->status !== 'active');

            if ($requiresWriteEntitlement) {
                $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            }

            if ($status === 'active' && $membership->status !== 'active') {
                app(\App\Services\Subscriptions\EntitlementService::class)
                ->assertCanAddWorkspaceMember($tenant, $lockedWorkspace);
            }

            DB::table('workspace_user')
                ->where('id', $membership->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->update([
                    'role' => $role,
                    'status' => $status,
                    'updated_at' => now(),
                ]);

            if ($status === 'inactive' && $membership->status !== 'inactive') {
                $this->deactivateBranchMemberships($lockedWorkspace, $tenant, $actor, $member);
            }

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.member.updated',
                (int) $member->getKey(),
                ['before' => $before, 'after' => $after],
            );
        });
    }

    public function remove(Workspace $workspace, Tenant $tenant, User $actor, User $member): void
    {
        DB::transaction(function () use ($workspace, $tenant, $actor, $member): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, false, 'members.manage');
            $this->assertActorStillCanManage($lockedWorkspace, $tenant, $actor);
            $actorMembership = $this->membership($lockedWorkspace, $tenant, $actor);
            $membership = $this->membership($lockedWorkspace, $tenant, $member);

            abort_unless($membership && $actorMembership, 404);

            if ($membership->role === 'admin' && $actorMembership->role !== 'owner') {
                throw new AuthorizationException('Only the workspace owner can remove an admin.');
            }

            if ($membership->role === 'owner') {
                throw ValidationException::withMessages([
                    'member' => 'مالک فضای کاری قابل حذف نیست.',
                ]);
            }

            $this->deactivateBranchMemberships($lockedWorkspace, $tenant, $actor, $member);

            DB::table('workspace_user')
                ->where('id', $membership->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->update([
                    'status' => 'inactive',
                    'updated_at' => now(),
                ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.member.removed',
                (int) $member->getKey(),
                ['role' => $membership->role, 'status' => $membership->status],
            );
        });
    }

    private function assertActorStillCanManage(Workspace $workspace, Tenant $tenant, User $actor): void
    {
        $accountEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();
        $tenantMembershipActive = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();
        $workspaceMembership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        if (! $accountEnabled
            || ! $tenantMembershipActive
            || ! $workspaceMembership
            || ! $this->workspacePermissions->allows(
                (string) $workspaceMembership->role,
                'members.manage',
                (int) $workspace->getKey(),
            )) {
            throw new AuthorizationException(
                'An active account with current Tenant and Workspace member-management access is required.'
            );
        }
    }

    private function deactivateBranchMemberships(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        User $member,
    ): void {
        $memberships = BranchMembership::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $member->getKey())
            ->where('status', 'active')
            ->lockForUpdate()
            ->get();

        foreach ($memberships as $branchMembership) {
            $wasDefault = $branchMembership->is_default;
            $branchMembership->forceFill([
                'status' => 'inactive',
                'is_default' => false,
            ])->save();

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'workspace.branch.member.workspace_access_revoked',
                (int) $member->getKey(),
                [
                    'branch_id' => (int) $branchMembership->branch_id,
                    'role' => $branchMembership->role,
                    'was_default' => $wasDefault,
                ],
            );
        }
    }

    private function lockWorkspace(Workspace $workspace, Tenant $tenant): Workspace
    {
        return Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function membership(Workspace $workspace, Tenant $tenant, User $member): ?object
    {
        return DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $member->getKey())
            ->lockForUpdate()
            ->first();
    }

    private function assertRole(Workspace $workspace, Tenant $tenant, string $role): void
    {
        if (! in_array($role, ['member', 'manager', 'admin'], true)
            && ! $this->workspacePermissions->isAssignableRole($workspace, $tenant, $role)) {
            throw ValidationException::withMessages([
                'role' => 'نقش انتخاب‌شده معتبر نیست.',
            ]);
        }
    }

    private function assertStatus(string $status): void
    {
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'status' => 'وضعیت انتخاب‌شده معتبر نیست.',
            ]);
        }
    }
}
