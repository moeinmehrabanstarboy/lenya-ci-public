<?php

namespace App\Services\Workspaces;

use App\Models\BranchMembership;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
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
            $actorMembership = $this->membership($lockedWorkspace, $tenant, $actor);

            if ($actorMembership !== null) {
                $this->assertCanDelegateRole($tenant, $lockedWorkspace, (string) $actorMembership->role, $role);
            }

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

            if ($member->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'email' => 'حساب غیرفعال را نمی‌توان به فضای کاری اضافه یا دوباره فعال کرد.',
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

            $this->authorization->assertCanAddMember($lockedWorkspace, $tenant);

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

                app(RecordPlatformIntelligenceEvent::class)->record(
                    eventName: 'feature.used',
                    userId: (int) $actor->getKey(),
                    tenantId: (int) $tenant->getKey(),
                    workspaceId: (int) $lockedWorkspace->getKey(),
                    module: 'workspace',
                    properties: ['feature_key' => 'workspace.member.add'],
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

            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'feature.used',
                userId: (int) $actor->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $lockedWorkspace->getKey(),
                module: 'workspace',
                properties: ['feature_key' => 'workspace.member.add'],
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
    ): bool {
        $this->assertStatus($status);

        return DB::transaction(function () use ($workspace, $tenant, $actor, $member, $role, $status): bool {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->assertRole($lockedWorkspace, $tenant, $role);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, false, 'members.manage');
            $actorMembership = $this->membership($lockedWorkspace, $tenant, $actor);
            $member = User::query()
                ->whereKey($member->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $membership = $this->membership($lockedWorkspace, $tenant, $member);

            abort_unless($membership && $actorMembership, 404);

            $tenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $member->getKey())
                ->lockForUpdate()
                ->first();

            if (! $tenantMembership) {
                abort(404);
            }

            if ($status === 'active' && $tenantMembership->status !== 'active') {
                throw ValidationException::withMessages([
                    'status' => 'ابتدا مالک حساب باید عضویت Tenant کاربر را دوباره فعال کند.',
                ]);
            }

            if ($status === 'active' && $member->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'status' => 'حساب اصلی کاربر غیرفعال است و عضویت فضای کاری قابل فعال‌سازی نیست.',
                ]);
            }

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
                return false;
            }

            $roleGrantIsNew = $role !== $membership->role
                || ($status === 'active' && $membership->status !== 'active');

            if ($roleGrantIsNew) {
                $this->assertCanDelegateRole($tenant, $lockedWorkspace, (string) $actorMembership->role, $role);
            }

            $currentPermissions = $this->workspacePermissions->permissionsFor(
                $membership->role,
                (int) $lockedWorkspace->getKey(),
                (int) $tenant->getKey(),
            );
            $requestedPermissions = $this->workspacePermissions->permissionsFor($role, (int) $lockedWorkspace->getKey(), (int) $tenant->getKey());
            $grantsAdditionalPermissions = array_diff($requestedPermissions, $currentPermissions) !== [];

            if ($grantsAdditionalPermissions && $member->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'role' => 'تا زمان فعال‌بودن حساب اصلی، افزایش مجوزهای عضو غیرفعال مجاز نیست.',
                ]);
            }

            if ($grantsAdditionalPermissions && $tenantMembership->status !== 'active') {
                throw ValidationException::withMessages([
                    'role' => 'برای افزایش مجوزها، عضویت فعال در Tenant لازم است.',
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
                $this->authorization->assertCanAddMember($lockedWorkspace, $tenant);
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

            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'feature.used',
                userId: (int) $actor->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $lockedWorkspace->getKey(),
                module: 'workspace',
                properties: ['feature_key' => 'workspace.member.update'],
            );

            return true;
        });
    }

    public function remove(Workspace $workspace, Tenant $tenant, User $actor, User $member): void
    {
        DB::transaction(function () use ($workspace, $tenant, $actor, $member): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, false, 'members.manage');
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

            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'feature.used',
                userId: (int) $actor->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $lockedWorkspace->getKey(),
                module: 'workspace',
                properties: ['feature_key' => 'workspace.member.remove'],
            );
        });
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

    private function accountIsEnabled(User $user): bool
    {
        return DB::table('users')
            ->where('id', $user->getKey())
            ->whereNull('disabled_at')
            ->exists();
    }

    private function hasActiveTenantMembership(Tenant $tenant, User $user): bool
    {
        return DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->exists();
    }

    /**
     * Never let an administrator assign or reactivate a custom role whose
     * effective grants exceed the administrator's own built-in role.
     */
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
            throw new AuthorizationException('نمی‌توانید نقشی را واگذار یا دوباره فعال کنید که مجوزهای آن از نقش فعلی شما بیشتر است.');
        }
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
