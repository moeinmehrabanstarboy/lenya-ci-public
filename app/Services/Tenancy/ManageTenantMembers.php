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

final class ManageTenantMembers
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    /**
     * Change the Tenant-level membership state without rewriting the member's
     * independent Workspace or Branch membership history.
     */
    public function updateStatus(User $actor, User $member, string $status): bool
    {
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'status' => 'وضعیت عضویت حساب معتبر نیست.',
            ]);
        }

        if ((int) $actor->getKey() === (int) $member->getKey()) {
            throw new AuthorizationException('A Tenant owner cannot change their own Tenant membership here.');
        }

        if ($actor->disabled_at !== null) {
            throw new AuthorizationException('A disabled account cannot manage Tenant memberships.');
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

            $accountStates = DB::table('users')
                ->whereIn('id', [$actor->getKey(), $member->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'disabled_at'])
                ->keyBy('id');

            $actorAccount = $accountStates->get($actor->getKey());
            $memberAccount = $accountStates->get($member->getKey());

            if (! $actorAccount || ! $memberAccount || $actorAccount->disabled_at !== null) {
                throw new AuthorizationException('An enabled account and active Tenant owner are required.');
            }

            $memberships = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('user_id', [$actor->getKey(), $member->getKey()])
                ->orderBy('user_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            $actorMembership = $memberships->get($actor->getKey());
            $targetMembership = $memberships->get($member->getKey());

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

            if ($status === 'active' && $memberAccount->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'status' => 'ابتدا وضعیت اصلی حساب کاربر باید توسط مسیر امنیت حساب بررسی و فعال شود.',
                ]);
            }

            if ($targetMembership->status === $status) {
                return false;
            }

            DB::table('tenant_user')
                ->where('id', $targetMembership->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $member->getKey())
                ->update([
                    'status' => $status,
                    'updated_at' => now(),
                ]);

            $auditWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereExists(function ($query) use ($tenant, $actor): void {
                    $query->selectRaw('1')
                        ->from('workspace_user')
                        ->whereColumn('workspace_user.workspace_id', 'workspaces.id')
                        ->where('workspace_user.tenant_id', $tenant->getKey())
                        ->where('workspace_user.user_id', $actor->getKey())
                        ->where('workspace_user.status', 'active');
                })
                ->orderByRaw("CASE WHEN type = 'personal' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->first();

            if (! $auditWorkspace) {
                throw new \RuntimeException('A Workspace is required to record Tenant membership audit history.');
            }

            $this->auditEvents->execute(
                $tenant,
                $auditWorkspace,
                $actor,
                'tenant.member.status_changed',
                (int) $member->getKey(),
                [
                    'status_before' => (string) $targetMembership->status,
                    'status_after' => $status,
                ],
            );

            return true;
        });
    }
}
