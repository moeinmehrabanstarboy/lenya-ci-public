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
        private readonly WorkspacePermission $workspacePermissions,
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
        sort($permissions, SORT_STRING);
        $this->assertValidName($name);

        DB::transaction(function () use ($workspace, $tenant, $actor, $name, $permissions): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);
            $this->assertCanDelegatePermissions($lockedWorkspace, $tenant, $actor, $permissions);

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
        sort($permissions, SORT_STRING);
        $this->assertValidName($name);

        DB::transaction(function () use ($workspace, $tenant, $actor, $roleKey, $name, $permissions): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);
            $this->assertCanDelegatePermissions($lockedWorkspace, $tenant, $actor, $permissions);

            $role = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role_key', $roleKey)
                ->lockForUpdate()
                ->first();

            abort_unless($role, 404);
            $this->assertUniqueName($tenant, $lockedWorkspace, $name, (int) $role->id);

            $before = $this->catalog->normalize(
                is_string($role->permissions)
                    ? (json_decode($role->permissions, true) ?: [])
                    : (array) $role->permissions,
            );
            sort($before, SORT_STRING);
            $after = $permissions;
            sort($after, SORT_STRING);

            $memberships = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role', $roleKey)
                ->orderBy('user_id')
                ->lockForUpdate()
                ->get(['user_id']);

            $invitations = DB::table('workspace_invitations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role', $roleKey)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $updatedRoleId = (int) $role->id;
            $updatedRoleKey = (string) $role->role_key;

            if ($memberships->isEmpty() && $invitations->isEmpty()) {
                DB::table('workspace_roles')
                    ->where('id', $role->id)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->update([
                        'name' => $name,
                        'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                        'updated_at' => now(),
                    ]);
            } else {
                // Version an assigned role instead of mutating its permission payload.
                // Database triggers continue to reject direct permission changes while
                // a role is referenced by any active/history membership or invitation.
                $newRoleKey = (string) Str::uuid();
                $newRoleId = DB::table('workspace_roles')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'role_key' => $newRoleKey,
                    'name' => '__role_update_'.str_replace('-', '', $newRoleKey),
                    'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('role', $roleKey)
                    ->update(['role' => $newRoleKey, 'updated_at' => now()]);

                DB::table('workspace_invitations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('role', $roleKey)
                    ->update(['role' => $newRoleKey, 'updated_at' => now()]);

                DB::table('workspace_roles')
                    ->where('id', $role->id)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->delete();

                // The assigned-role trigger permits a cosmetic rename while the
                // permission payload and immutable scope remain unchanged.
                DB::table('workspace_roles')
                    ->where('id', $newRoleId)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->update([
                        'name' => $name,
                        'updated_at' => now(),
                    ]);

                $updatedRoleId = (int) $newRoleId;
                $updatedRoleKey = $newRoleKey;
            }

            DB::table('workspace_role_history')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'from_role_key' => (string) $role->role_key,
                'to_role_key' => $updatedRoleKey,
                'name_before' => (string) $role->name,
                'name_after' => $name,
                'permissions_before' => json_encode($before, JSON_THROW_ON_ERROR),
                'permissions_after' => json_encode($after, JSON_THROW_ON_ERROR),
                'changed_by' => $actor->getKey(),
                'created_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.role.updated',
                $updatedRoleId,
                [
                    'role_key_before' => (string) $role->role_key,
                    'role_key_after' => $updatedRoleKey,
                    'name_before' => (string) $role->name,
                    'name_after' => $name,
                    'permission_count_before' => count($before),
                    'permission_count_after' => count($after),
                    'permissions_before_hash' => hash('sha256', implode("\n", $before)),
                    'permissions_after_hash' => hash('sha256', implode("\n", $after)),
                ],
            );
        }, 3);
    }

    public function copy(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        string $sourceRoleKey,
        string $name,
    ): void {
        $name = trim($name);
        $this->assertValidName($name);

        DB::transaction(function () use ($workspace, $tenant, $actor, $sourceRoleKey, $name): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);

            $source = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role_key', $sourceRoleKey)
                ->lockForUpdate()
                ->first();

            abort_unless($source, 404);

            $permissions = is_string($source->permissions)
                ? (json_decode($source->permissions, true) ?: [])
                : (array) $source->permissions;
            $permissions = $this->catalog->normalize($permissions);
            sort($permissions, SORT_STRING);
            $this->assertCanDelegatePermissions($lockedWorkspace, $tenant, $actor, $permissions);
            $this->assertUniqueName($tenant, $lockedWorkspace, $name);

            $roleCount = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->count();

            if ($roleCount >= 50) {
                throw ValidationException::withMessages([
                    'name' => 'برای هر فضای کاری حداکثر ۵۰ نقش سفارشی قابل تعریف است.',
                ]);
            }

            $newRoleId = DB::table('workspace_roles')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'role_key' => (string) Str::uuid(),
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
                (int) $newRoleId,
                [
                    'source_role_id' => (int) $source->id,
                    'name' => $name,
                    'permission_count' => count($permissions),
                ],
            );
        }, 3);
    }

    public function delete(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        string $roleKey,
    ): void {
        DB::transaction(function () use ($workspace, $tenant, $actor, $roleKey): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, false, 'members.manage');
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

    private function assertValidName(string $name): void
    {
        $normalized = mb_strtolower(trim($name));

        if ($normalized === '' || mb_strlen($normalized) > 100) {
            throw ValidationException::withMessages([
                'name' => 'نام نقش باید بین ۱ تا ۱۰۰ نویسه باشد.',
            ]);
        }

        if (in_array($normalized, ['owner', 'admin', 'manager', 'member'], true)) {
            throw ValidationException::withMessages([
                'name' => 'نام نقش‌های سیستمی رزرو شده است و برای نقش سفارشی قابل استفاده نیست.',
            ]);
        }
    }

    private function assertUniqueName(Tenant $tenant, Workspace $workspace, string $name, ?int $exceptId = null): void
    {
        $query = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]);

        if ($exceptId !== null) {
            $query->where('id', '<>', $exceptId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => 'نقشی با این نام در این فضای کاری وجود دارد.',
            ]);
        }
    }

    /** @param list<string> $permissions */
    private function assertCanDelegatePermissions(Workspace $workspace, Tenant $tenant, User $actor, array $permissions): void
    {
        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->first();

        $actorPermissions = $membership
            ? $this->workspacePermissions->permissionsFor(
                (string) $membership->pivot->role,
                (int) $workspace->getKey(),
                (int) $tenant->getKey(),
            )
            : [];

        if (array_diff($permissions, $actorPermissions) !== []) {
            throw new AuthorizationException('A role administrator cannot grant permissions they do not hold.');
        }
    }

    private function lockWorkspace(Workspace $workspace, Tenant $tenant): Workspace
    {
        return Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function assertRoleAdministrator(Workspace $workspace, Tenant $tenant, User $actor): void
    {
        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->first();

        if (! $membership || ! in_array($membership->pivot->role, ['owner', 'admin'], true)) {
            throw new AuthorizationException('Only the workspace owner or administrator can manage custom roles.');
        }
    }
}
