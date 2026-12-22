<?php

namespace App\Services\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspacePermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManageWorkspaceRoles
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspacePermissionCatalog $catalog,
        private readonly WorkspacePermission $permissions,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function create(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        string $name,
        array $permissions,
    ): void {
        $name = trim($name);
        $permissions = $this->catalog->normalize($permissions);

        if ($name === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages([
                'name' => 'نام نقش باید بین ۱ تا ۱۰۰ نویسه باشد.',
            ]);
        }

        DB::transaction(function () use ($workspace, $tenant, $actor, $name, $permissions): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $actorRole = $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);
            $this->assertCanDelegatePermissions($actorRole, $lockedWorkspace, $permissions);

            $duplicate = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'name' => 'نقشی با این نام در این فضای کاری وجود دارد.',
                ]);
            }

            $roleCount = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->count();

            if ($roleCount >= 50) {
                throw ValidationException::withMessages([
                    'name' => 'برای هر فضای کاری حداکثر ۵۰ نقش سفارشی قابل تعریف است.',
                ]);
            }

            $roleKey = (string) Str::uuid();
            $roleId = DB::table('workspace_roles')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'role_key' => $roleKey,
                'name' => $name,
                'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.role.created',
                (int) $roleId,
                ['name' => $name, 'permission_count' => count($permissions)],
            );
        });
    }


    public function update(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        string $roleKey,
        string $name,
        array $permissions,
    ): void {
        $name = trim($name);
        $permissions = $this->catalog->normalize($permissions);

        if ($name === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages([
                'name' => 'نام نقش باید بین ۱ تا ۱۰۰ نویسه باشد.',
            ]);
        }

        DB::transaction(function () use ($workspace, $tenant, $actor, $roleKey, $name, $permissions): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $actorRole = $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);
            $this->assertCanDelegatePermissions($actorRole, $lockedWorkspace, $permissions);

            $role = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role_key', $roleKey)
                ->lockForUpdate()
                ->first();

            abort_unless($role, 404);

            // The schema deliberately makes a role immutable once it has ever
            // been used by a membership or invitation. Preserve that historical
            // contract here instead of leaking a database-trigger exception.
            $hasMembershipHistory = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role', $roleKey)
                ->exists();
            $hasInvitationHistory = DB::table('workspace_invitations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role', $roleKey)
                ->exists();

            if ($hasMembershipHistory || $hasInvitationHistory) {
                throw ValidationException::withMessages([
                    'role' => 'این نقش سابقه استفاده دارد و برای حفظ سوابق دسترسی قابل ویرایش نیست؛ از قابلیت کپی نقش استفاده کنید.',
                ]);
            }

            $duplicate = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role_key', '!=', $roleKey)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'name' => 'نقشی با این نام در این فضای کاری وجود دارد.',
                ]);
            }

            $previousPermissions = is_string($role->permissions)
                ? json_decode($role->permissions, true)
                : $role->permissions;
            $previousPermissions = is_array($previousPermissions) ? array_values($previousPermissions) : [];

            DB::table('workspace_roles')
                ->where('id', $role->id)
                ->update([
                    'name' => $name,
                    'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.role.updated',
                (int) $role->id,
                [
                    'name_before' => $role->name,
                    'name_after' => $name,
                    'permissions_before' => $previousPermissions,
                    'permissions_after' => $permissions,
                ],
            );
        });
    }

    public function copy(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        string $sourceRoleKey,
        string $name,
        ?array $requestedPermissions = null,
    ): void {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages([
                'name' => 'نام نقش باید بین ۱ تا ۱۰۰ نویسه باشد.',
            ]);
        }

        DB::transaction(function () use ($workspace, $tenant, $actor, $sourceRoleKey, $name, $requestedPermissions): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $actorRole = $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);

            $source = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role_key', $sourceRoleKey)
                ->lockForUpdate()
                ->first();

            abort_unless($source, 404);

            $duplicate = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'name' => 'نقشی با این نام در این فضای کاری وجود دارد.',
                ]);
            }

            $roleCount = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->count();

            if ($roleCount >= 50) {
                throw ValidationException::withMessages([
                    'name' => 'برای هر فضای کاری حداکثر ۵۰ نقش سفارشی قابل تعریف است.',
                ]);
            }

            $sourcePermissions = is_string($source->permissions)
                ? json_decode($source->permissions, true)
                : $source->permissions;
            $permissionsToCopy = $requestedPermissions
                ?? (is_array($sourcePermissions) ? $sourcePermissions : []);
            $permissions = $this->catalog->normalize($permissionsToCopy);
            $this->assertCanDelegatePermissions($actorRole, $lockedWorkspace, $permissions);

            $roleKey = (string) Str::uuid();
            $roleId = DB::table('workspace_roles')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'role_key' => $roleKey,
                'name' => $name,
                'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.role.copied',
                (int) $roleId,
                [
                    'source_role_id' => (int) $source->id,
                    'source_name' => $source->name,
                    'name' => $name,
                    'permission_count' => count($permissions),
                ],
            );
        });
    }

    public function delete(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        string $roleKey,
    ): void {
        DB::transaction(function () use ($workspace, $tenant, $actor, $roleKey): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);

            $role = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role_key', $roleKey)
                ->lockForUpdate()
                ->first();

            abort_unless($role, 404);

            $hasMemberships = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role', $roleKey)
                ->exists();

            $hasInvitations = DB::table('workspace_invitations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role', $roleKey)
                ->exists();

            if ($hasMemberships || $hasInvitations) {
                throw ValidationException::withMessages([
                    'role' => 'ابتدا نقش را از اعضا و دعوت‌نامه‌های مرتبط بردارید؛ سپس می‌توانید آن را حذف کنید.',
                ]);
            }

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.role.deleted',
                (int) $role->id,
                ['name' => $role->name],
            );

            DB::table('workspace_roles')->where('id', $role->id)->delete();
        });
    }

    private function lockWorkspace(Workspace $workspace, Tenant $tenant): Workspace
    {
        return Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function assertRoleAdministrator(Workspace $workspace, Tenant $tenant, User $actor): string
    {
        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->first();

        if (! $membership || ! in_array($membership->pivot->role, ['owner', 'admin'], true)) {
            throw new AuthorizationException('Only the workspace owner or administrator can manage custom roles.');
        }

        return (string) $membership->pivot->role;
    }

    /**
     * Administrators may delegate only permissions that their built-in role
     * already grants. Owners retain the full catalog ceiling. This is a
     * fail-closed guard if future catalog entries become more privileged.
     *
     * @param  list<string>  $permissions
     */
    private function assertCanDelegatePermissions(
        string $actorRole,
        Workspace $workspace,
        array $permissions,
    ): void {
        if ($actorRole === 'owner') {
            return;
        }

        $actorPermissions = $this->permissions->permissionsFor(
            $actorRole,
            (int) $workspace->getKey(),
        );
        $notDelegable = array_values(array_diff($permissions, $actorPermissions));

        if ($notDelegable !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'نمی‌توانید مجوزهایی را واگذار کنید که نقش فعلی شما در این فضای کاری ندارد.',
            ]);
        }
    }
}
