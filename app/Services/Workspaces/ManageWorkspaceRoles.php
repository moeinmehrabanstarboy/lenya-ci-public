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
            $delegablePermissions = $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);
            $this->assertCanDelegatePermissions($permissions, $delegablePermissions);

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
            $delegablePermissions = $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);
            $this->assertCanDelegatePermissions($permissions, $delegablePermissions);

            $role = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role_key', $roleKey)
                ->lockForUpdate()
                ->first();

            abort_unless($role, 404);

            // Preserve permission history: once a role has ever been assigned or
            // used in an invitation, its definition is immutable. Copy it instead.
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
                    'role' => 'این نقش سابقه عضویت یا دعوت دارد و برای حفظ سوابق دسترسی قابل ویرایش نیست؛ آن را کپی کنید.',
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
            $delegablePermissions = $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);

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
            $this->assertCanDelegatePermissions($permissions, $delegablePermissions);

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

    /**
     * @return list<string>
     */
    private function assertRoleAdministrator(Workspace $workspace, Tenant $tenant, User $actor): array
    {
        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        if (! $membership || ! in_array($membership->role, ['owner', 'admin'], true)) {
            throw new AuthorizationException('Only the workspace owner or administrator can manage custom roles.');
        }

        return $this->permissions->permissionsFor(
            (string) $membership->role,
            (int) $workspace->getKey(),
        );
    }

    /**
     * @param  list<string>  $requested
     * @param  list<string>  $delegable
     */
    private function assertCanDelegatePermissions(array $requested, array $delegable): void
    {
        if (array_diff($requested, $delegable) !== []) {
            throw new AuthorizationException('An administrator cannot delegate permissions they do not hold.');
        }
    }
}
