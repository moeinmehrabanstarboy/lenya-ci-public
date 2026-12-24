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
        $this->assertValidName($name);

        DB::transaction(function () use ($workspace, $tenant, $actor, $name, $permissions): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);
            $permissions = $this->catalog->normalizeForWorkspace(
                $permissions,
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
            );
            sort($permissions, SORT_STRING);
            $this->assertCanDelegatePermissions($lockedWorkspace, $tenant, $actor, $permissions);
            $this->assertUniqueName($tenant, $lockedWorkspace, $name);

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
        }, 3);
    }

    /**
     * Update a custom role's grants. Unassigned roles keep their identity;
     * assigned roles are replaced and their member/invitation references move
     * atomically because the database keeps assigned role definitions immutable.
     */
    public function update(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        string $roleKey,
        string $name,
        array $permissions,
    ): void {
        $name = trim($name);
        $this->assertValidName($name);

        DB::transaction(function () use ($workspace, $tenant, $actor, $roleKey, $name, $permissions): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'members.manage');
            $this->assertRoleAdministrator($lockedWorkspace, $tenant, $actor);
            $permissions = $this->catalog->normalizeForWorkspace(
                $permissions,
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
            );
            sort($permissions, SORT_STRING);

            $role = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role_key', $roleKey)
                ->lockForUpdate()
                ->first();

            abort_unless($role, 404);
            $this->assertUniqueName($tenant, $lockedWorkspace, $name, (int) $role->id);
            $beforePermissions = $this->storedPermissions($role->permissions, $tenant, $lockedWorkspace);
            $this->assertCanDelegatePermissions($lockedWorkspace, $tenant, $actor, $permissions);

            // Database guards intentionally reject UPDATE/DELETE of assigned role
            // definitions. When references exist, replace the immutable role
            // identity and move every membership/invitation in this transaction.
            $memberIds = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role', $roleKey)
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $invitationIds = DB::table('workspace_invitations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role', $roleKey)
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $nextRoleId = (int) $role->id;
            $nextRoleKey = $roleKey;

            if ($memberIds !== [] || $invitationIds !== []) {
                $timestamp = now();

                if ($memberIds !== []) {
                    DB::table('workspace_user')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->whereIn('id', $memberIds)
                        ->where('role', $roleKey)
                        ->update(['role' => 'member', 'updated_at' => $timestamp]);
                }

                if ($invitationIds !== []) {
                    DB::table('workspace_invitations')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->whereIn('id', $invitationIds)
                        ->where('role', $roleKey)
                        ->update(['role' => 'member', 'updated_at' => $timestamp]);
                }

                $remainingMembers = DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('role', $roleKey)
                    ->exists();
                $remainingInvitations = DB::table('workspace_invitations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('role', $roleKey)
                    ->exists();

                if ($remainingMembers || $remainingInvitations) {
                    throw new \RuntimeException('Workspace role references changed during the update.');
                }

                $deleted = DB::table('workspace_roles')
                    ->where('id', $role->id)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('role_key', $roleKey)
                    ->delete();

                if ($deleted !== 1) {
                    throw new \RuntimeException('The previous Workspace role could not be retired safely.');
                }

                $nextRoleKey = (string) Str::uuid();
                $nextRoleId = (int) DB::table('workspace_roles')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'role_key' => $nextRoleKey,
                    'name' => $name,
                    'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                    'created_by' => $actor->getKey(),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                if ($memberIds !== []) {
                    $updatedMembers = DB::table('workspace_user')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->whereIn('id', $memberIds)
                        ->where('role', 'member')
                        ->update(['role' => $nextRoleKey, 'updated_at' => $timestamp]);

                    if ($updatedMembers !== count($memberIds)) {
                        throw new \RuntimeException('Workspace member role references could not be restored safely.');
                    }
                }

                if ($invitationIds !== []) {
                    $updatedInvitations = DB::table('workspace_invitations')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->whereIn('id', $invitationIds)
                        ->where('role', 'member')
                        ->update(['role' => $nextRoleKey, 'updated_at' => $timestamp]);

                    if ($updatedInvitations !== count($invitationIds)) {
                        throw new \RuntimeException('Workspace invitation role references could not be restored safely.');
                    }
                }
            } else {
                DB::table('workspace_roles')
                    ->where('id', $role->id)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->update([
                        'name' => $name,
                        'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                        'updated_at' => now(),
                    ]);
            }

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.role.updated',
                $nextRoleId,
                [
                    'name_before' => (string) $role->name,
                    'name_after' => $name,
                    'permissions_before' => $beforePermissions,
                    'permissions_after' => $permissions,
                    'role_id_before' => (int) $role->id,
                    'role_id_after' => $nextRoleId,
                    'role_key_before' => $roleKey,
                    'role_key_after' => $nextRoleKey,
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
            $this->assertUniqueName($tenant, $lockedWorkspace, $name);

            $permissions = $this->storedPermissions($source->permissions, $tenant, $lockedWorkspace);
            $this->assertCanDelegatePermissions($lockedWorkspace, $tenant, $actor, $permissions);

            $newRoleKey = (string) Str::uuid();
            $newRoleId = DB::table('workspace_roles')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'role_key' => $newRoleKey,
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

            DB::table('workspace_roles')
                ->where('id', $role->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->delete();
        }, 3);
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

    /** @return list<string> */
    private function storedPermissions(mixed $stored, Tenant $tenant, Workspace $workspace): array
    {
        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'permissions' => 'مجوزهای ذخیره‌شده این نقش معتبر نیستند؛ ابتدا نقش را بررسی کنید.',
            ]);
        }

        return $this->catalog->normalizeForWorkspace(
            $decoded,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        );
    }

    /** @param list<string> $permissions */
    private function assertCanDelegatePermissions(Workspace $workspace, Tenant $tenant, User $actor, array $permissions): void
    {
        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->first();

        $actorPermissions = $membership
            ? $this->workspacePermissions->permissionsFor(
                (string) $membership->pivot->role,
                (int) $workspace->getKey(),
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
        // Revalidate mutable identity state while holding the same locks used by
        // Tenant suspension/account disablement and Workspace membership changes.
        // The Workspace itself is locked by the caller before these rows.
        $lockedActor = User::query()
            ->whereKey($actor->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ($lockedActor->disabled_at !== null) {
            throw new AuthorizationException('Disabled accounts cannot manage Workspace roles.');
        }

        $tenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $lockedActor->getKey())
            ->lockForUpdate()
            ->first();

        if (! $tenantMembership || $tenantMembership->status !== 'active') {
            throw new AuthorizationException('An active Tenant membership is required to manage Workspace roles.');
        }

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $lockedActor->getKey())
            ->lockForUpdate()
            ->first();

        if (
            ! $membership
            || $membership->status !== 'active'
            || ! in_array($membership->role, ['owner', 'admin'], true)
        ) {
            throw new AuthorizationException('Only the active Workspace owner or administrator can manage custom roles.');
        }
    }
}
