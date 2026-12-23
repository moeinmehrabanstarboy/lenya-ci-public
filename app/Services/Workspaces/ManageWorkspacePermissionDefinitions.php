<?php

namespace App\Services\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspacePermissionDefinition;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageWorkspacePermissionDefinitions
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function create(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        string $code,
        string $name,
        ?string $description = null,
    ): WorkspacePermissionDefinition {
        $code = strtolower(trim($code));
        $name = trim($name);
        $description = $description === null ? null : trim($description);

        if (! preg_match('/\A[a-z][a-z0-9_]{2,39}\z/D', $code)) {
            throw ValidationException::withMessages([
                'code' => 'شناسه مجوز باید با حرف انگلیسی شروع شود و فقط شامل حروف کوچک، عدد و زیرخط باشد.',
            ]);
        }

        if ($name === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages([
                'name' => 'نام مجوز باید بین ۱ تا ۱۰۰ نویسه باشد.',
            ]);
        }

        if ($description !== null && mb_strlen($description) > 500) {
            throw ValidationException::withMessages([
                'description' => 'توضیحات مجوز نمی‌تواند بیش از ۵۰۰ نویسه باشد.',
            ]);
        }

        return DB::transaction(function () use (
            $workspace,
            $tenant,
            $actor,
            $code,
            $name,
            $description,
        ): WorkspacePermissionDefinition {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->assertCanManageDefinitions($lockedWorkspace, $tenant, $actor);

            $exists = WorkspacePermissionDefinition::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('code', $code)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'code' => 'این شناسه از قبل در همین فضای کاری تعریف شده است.',
                ]);
            }

            $count = WorkspacePermissionDefinition::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->count();

            if ($count >= 40) {
                throw ValidationException::withMessages([
                    'code' => 'هر فضای کاری حداکثر می‌تواند ۴۰ مجوز اختصاصی تعریف کند.',
                ]);
            }

            $definition = WorkspacePermissionDefinition::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'code' => $code,
                'permission_key' => 'workspace.custom.'.$code,
                'name' => $name,
                'description' => $description === '' ? null : $description,
                'created_by' => $actor->getKey(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.permission.created',
                (int) $definition->getKey(),
                [
                    'name' => $name,
                    'permission_key' => $definition->permission_key,
                ],
            );

            return $definition;
        }, 3);
    }

    public function delete(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        int $definitionId,
    ): void {
        DB::transaction(function () use ($workspace, $tenant, $actor, $definitionId): void {
            $lockedWorkspace = $this->lockWorkspace($workspace, $tenant);
            $this->assertCanManageDefinitions($lockedWorkspace, $tenant, $actor);

            $definition = WorkspacePermissionDefinition::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($definitionId)
                ->lockForUpdate()
                ->firstOrFail();

            $roles = DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->lockForUpdate()
                ->get(['id', 'permissions']);

            foreach ($roles as $role) {
                $grants = is_string($role->permissions)
                    ? json_decode($role->permissions, true)
                    : $role->permissions;

                if (! is_array($grants)) {
                    throw ValidationException::withMessages([
                        'permission' => 'مجوزهای ذخیره‌شده یکی از نقش‌ها معتبر نیست؛ پیش از حذف تعریف، نقش را بررسی کنید.',
                    ]);
                }

                if (in_array($definition->permission_key, $grants, true)) {
                    throw ValidationException::withMessages([
                        'permission' => 'این مجوز در یک نقش سفارشی استفاده می‌شود؛ ابتدا آن را از نقش مربوط حذف کنید.',
                    ]);
                }
            }

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.permission.deleted',
                (int) $definition->getKey(),
                [
                    'name' => $definition->name,
                    'permission_key' => $definition->permission_key,
                ],
            );

            $definition->delete();
        }, 3);
    }

    private function lockWorkspace(Workspace $workspace, Tenant $tenant): Workspace
    {
        return Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function assertCanManageDefinitions(Workspace $workspace, Tenant $tenant, User $actor): void
    {
        $this->authorization->assertCanManage($workspace, $tenant, $actor, true, 'members.manage');

        // Match Workspace lifecycle lock order and recheck all mutable
        // identity links after taking their locks to prevent stale grants.
        $lockedActor = User::query()
            ->whereKey($actor->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ($lockedActor->disabled_at !== null) {
            throw new AuthorizationException('Disabled accounts cannot manage Workspace permission definitions.');
        }

        $tenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $lockedActor->getKey())
            ->lockForUpdate()
            ->first();

        if (! $tenantMembership || $tenantMembership->status !== 'active') {
            throw new AuthorizationException('An active Tenant membership is required.');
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
            throw new AuthorizationException('Only an active Workspace owner or administrator can manage permission definitions.');
        }
    }
}
