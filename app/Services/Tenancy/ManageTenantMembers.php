<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class ManageTenantMembers
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    /**
     * @return list<array{
     *     id:int,
     *     name:string,
     *     email:string,
     *     role:string,
     *     status:string,
     *     isDisabled:bool,
     *     activeWorkspaceCount:int,
     *     inactiveWorkspaceCount:int,
     *     canChangeStatus:bool
     * }>
     */
    public function members(User $actor): array
    {
        $tenantId = $this->currentTenant->id();

        if (! $tenantId || ! $this->hasActiveOwnerAccess($actor, (int) $tenantId)) {
            throw new AuthorizationException('Only an active Tenant owner can view Tenant members.');
        }

        $workspaceCounts = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->select('user_id')
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count")
            ->selectRaw("SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_count")
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        return DB::table('tenant_user as membership')
            ->join('users', 'users.id', '=', 'membership.user_id')
            ->where('membership.tenant_id', $tenantId)
            ->orderByRaw("CASE WHEN membership.role = 'owner' THEN 0 ELSE 1 END")
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->get([
                'users.id',
                'users.name',
                'users.email',
                'users.disabled_at',
                'membership.role',
                'membership.status',
            ])
            ->map(function (object $member) use ($workspaceCounts, $actor): array {
                $counts = $workspaceCounts->get($member->id);

                return [
                    'id' => (int) $member->id,
                    'name' => (string) $member->name,
                    'email' => (string) $member->email,
                    'role' => (string) $member->role,
                    'status' => (string) $member->status,
                    'isDisabled' => $member->disabled_at !== null,
                    'activeWorkspaceCount' => (int) ($counts->active_count ?? 0),
                    'inactiveWorkspaceCount' => (int) ($counts->inactive_count ?? 0),
                    'canChangeStatus' => $member->role !== 'owner'
                        && (int) $member->id !== (int) $actor->getKey(),
                ];
            })
            ->all();
    }

    /**
     * Change Tenant-level status only. Workspace and Branch membership rows
     * remain intact and independently auditable.
     */
    public function updateStatus(User $actor, User $member, string $status): bool
    {
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'status' => 'وضعیت عضویت حساب معتبر نیست.',
            ]);
        }

        if ((int) $actor->getKey() === (int) $member->getKey()) {
            throw new AuthorizationException('A Tenant owner cannot change their own Tenant membership.');
        }

        $tenantId = $this->currentTenant->id();

        if (! $tenantId) {
            throw new AuthorizationException('An active Tenant context is required.');
        }

        return DB::transaction(function () use ($actor, $member, $status, $tenantId): bool {
            $tenant = Tenant::query()
                ->whereKey($tenantId)
                ->lockForUpdate()
                ->firstOrFail();

            // Keep the lock order aligned with Workspace ownership transfer:
            // Workspace rows -> User rows -> Tenant memberships -> Workspace memberships.
            // This serializes account suspension against concurrent ownership transfer.
            $workspaceIds = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $ownedWorkspaceIds = $status === 'inactive' && $workspaceIds !== []
                ? DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->whereIn('workspace_id', $workspaceIds)
                    ->where('user_id', $member->getKey())
                    ->where('role', 'owner')
                    ->where('status', 'active')
                    ->orderBy('workspace_id')
                    ->pluck('workspace_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                : collect();

            $candidateOwnerIds = $ownedWorkspaceIds->isEmpty()
                ? collect()
                : DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->whereIn('workspace_id', $ownedWorkspaceIds->all())
                    ->where('role', 'owner')
                    ->where('status', 'active')
                    ->orderBy('user_id')
                    ->distinct()
                    ->pluck('user_id');

            $lockedUserIds = collect([$actor->getKey(), $member->getKey()])
                ->merge($candidateOwnerIds)
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $accounts = User::query()
                ->whereIn('id', $lockedUserIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lockedActor = $accounts->get($actor->getKey());
            $lockedMember = $accounts->get($member->getKey());

            if (
                ! $lockedActor
                || ! $lockedMember
                || $lockedActor->disabled_at !== null
            ) {
                throw new AuthorizationException('An enabled account is required to manage Tenant members.');
            }

            $memberships = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('user_id', $lockedUserIds)
                ->orderBy('user_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            $actorMembership = $memberships->get($lockedActor->getKey());
            $targetMembership = $memberships->get($lockedMember->getKey());

            if (
                ! $actorMembership
                || $actorMembership->status !== 'active'
                || $actorMembership->role !== 'owner'
            ) {
                throw new AuthorizationException('Only an active Tenant owner can manage Tenant memberships.');
            }

            if (! $targetMembership) {
                abort(404);
            }

            if ($targetMembership->role === 'owner') {
                throw ValidationException::withMessages([
                    'member' => 'عضویت مالک حساب از این بخش قابل تعلیق یا تغییر نیست.',
                ]);
            }

            if ($status === 'active' && $lockedMember->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'status' => 'ابتدا وضعیت اصلی حساب کاربر باید از مسیر امنیت حساب بررسی و فعال شود.',
                ]);
            }

            if ($targetMembership->status === $status) {
                return false;
            }

            $activeWorkspaceOwners = $ownedWorkspaceIds->isEmpty()
                ? collect()
                : DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->whereIn('workspace_id', $ownedWorkspaceIds->all())
                    ->where('role', 'owner')
                    ->where('status', 'active')
                    ->orderBy('workspace_id')
                    ->orderBy('user_id')
                    ->lockForUpdate()
                    ->get(['workspace_id', 'user_id']);

            if ($status === 'inactive') {
                foreach ($ownedWorkspaceIds as $workspaceId) {
                    $hasAnotherEligibleOwner = $activeWorkspaceOwners
                        ->where('workspace_id', $workspaceId)
                        ->contains(function (object $workspaceOwner) use ($lockedMember, $accounts, $memberships): bool {
                            $ownerId = (int) $workspaceOwner->user_id;

                            if ($ownerId === (int) $lockedMember->getKey()) {
                                return false;
                            }

                            $ownerAccount = $accounts->get($ownerId);
                            $ownerTenantMembership = $memberships->get($ownerId);

                            return $ownerAccount !== null
                                && $ownerAccount->disabled_at === null
                                && $ownerTenantMembership !== null
                                && $ownerTenantMembership->status === 'active';
                        });

                    if (! $hasAnotherEligibleOwner) {
                        throw ValidationException::withMessages([
                            'member' => 'این کاربر آخرین مالک فعال یک فضای کاری است؛ ابتدا مالکیت را به عضو فعال دیگری منتقل کنید.',
                        ]);
                    }
                }
            }

            $targetMembership = $memberships->get($lockedMember->getKey());

            if (
                ! $actorMembership
                || $actorMembership->status !== 'active'
                || $actorMembership->role !== 'owner'
            ) {
                throw new AuthorizationException('Only an active Tenant owner can manage Tenant memberships.');
            }

            if (! $targetMembership) {
                abort(404);
            }

            if ($targetMembership->role === 'owner') {
                throw ValidationException::withMessages([
                    'member' => 'عضویت مالک حساب از این بخش قابل تعلیق یا تغییر نیست.',
                ]);
            }

            if ($status === 'active' && $lockedMember->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'status' => 'ابتدا وضعیت اصلی حساب کاربر باید از مسیر امنیت حساب بررسی و فعال شود.',
                ]);
            }

            if ($targetMembership->status === $status) {
                return false;
            }

            if ($status === 'inactive') {
                $ownedWorkspaceIds = DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('user_id', $lockedMember->getKey())
                    ->where('role', 'owner')
                    ->where('status', 'active')
                    ->orderBy('workspace_id')
                    ->pluck('workspace_id');

                foreach ($ownedWorkspaceIds as $workspaceId) {
                    $hasAnotherEligibleOwner = DB::table('workspace_user as workspace_owners')
                        ->join('tenant_user as tenant_memberships', function ($join): void {
                            $join->on('tenant_memberships.tenant_id', '=', 'workspace_owners.tenant_id')
                                ->on('tenant_memberships.user_id', '=', 'workspace_owners.user_id');
                        })
                        ->join('users', 'users.id', '=', 'workspace_owners.user_id')
                        ->where('workspace_owners.tenant_id', $tenant->getKey())
                        ->where('workspace_owners.workspace_id', $workspaceId)
                        ->where('workspace_owners.role', 'owner')
                        ->where('workspace_owners.status', 'active')
                        ->where('tenant_memberships.status', 'active')
                        ->whereNull('users.disabled_at')
                        ->where('workspace_owners.user_id', '<>', $lockedMember->getKey())
                        ->exists();

                    if (! $hasAnotherEligibleOwner) {
                        throw ValidationException::withMessages([
                            'member' => 'این کاربر آخرین مالک فعال یک فضای کاری است؛ ابتدا مالکیت را به عضو فعال دیگری منتقل کنید.',
                        ]);
                    }
                }
            }

            DB::table('tenant_user')
                ->where('id', $targetMembership->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $lockedMember->getKey())
                ->update([
                    'status' => $status,
                    'updated_at' => now(),
                ]);

            $auditWorkspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->orderByRaw("CASE WHEN type = 'personal' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->first();

            if (! $auditWorkspace) {
                throw new RuntimeException('A Workspace is required to audit Tenant membership changes.');
            }

            $this->auditEvents->execute(
                $tenant,
                $auditWorkspace,
                $lockedActor,
                'tenant.member.status_changed',
                (int) $lockedMember->getKey(),
                [
                    'status_before' => (string) $targetMembership->status,
                    'status_after' => $status,
                ],
            );

            return true;
        }, 3);
    }

    private function hasActiveOwnerAccess(User $actor, int $tenantId): bool
    {
        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();

        return $accountIsEnabled
            && DB::table('tenant_user')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $actor->getKey())
                ->where('role', 'owner')
                ->where('status', 'active')
                ->exists();
    }
}
