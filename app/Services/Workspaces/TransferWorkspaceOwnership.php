<?php

namespace App\Services\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferWorkspaceOwnership
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function execute(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        User $newOwner,
    ): WorkspaceOwnershipTransfer {
        if ((int) $actor->getKey() === (int) $newOwner->getKey()) {
            throw ValidationException::withMessages([
                'owner' => 'مالک فعلی از قبل مالک این فضای کاری است.',
            ]);
        }

        return DB::transaction(function () use ($workspace, $tenant, $actor, $newOwner): WorkspaceOwnershipTransfer {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $accounts = User::query()
                ->whereIn('id', [$actor->getKey(), $newOwner->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lockedActor = $accounts->get($actor->getKey());
            $lockedNewOwner = $accounts->get($newOwner->getKey());

            if (! $lockedActor || ! $lockedNewOwner || $lockedActor->disabled_at !== null || $lockedNewOwner->disabled_at !== null) {
                throw new AuthorizationException('Both ownership-transfer accounts must be enabled.');
            }

            $tenantMemberships = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('user_id', [$lockedActor->getKey(), $lockedNewOwner->getKey()])
                ->orderBy('user_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            $actorTenantMembership = $tenantMemberships->get($lockedActor->getKey());
            $targetTenantMembership = $tenantMemberships->get($lockedNewOwner->getKey());

            if (
                ! $actorTenantMembership
                || $actorTenantMembership->status !== 'active'
                || ! $targetTenantMembership
                || $targetTenantMembership->status !== 'active'
            ) {
                throw ValidationException::withMessages([
                    'owner' => 'مالک فعلی و مالک جدید باید عضو فعال همین Tenant باشند.',
                ]);
            }

            $memberships = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('user_id', [$lockedActor->getKey(), $lockedNewOwner->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            $currentMembership = $memberships->get($actor->getKey());
            $targetMembership = $memberships->get($newOwner->getKey());

            if (
                ! $currentMembership
                || $currentMembership->role !== 'owner'
                || $currentMembership->status !== 'active'
            ) {
                abort(403, 'Only the active workspace owner can request an ownership transfer.');
            }

            if (
                ! $targetMembership
                || $targetMembership->status !== 'active'
                || $targetMembership->role === 'owner'
            ) {
                throw ValidationException::withMessages([
                    'owner' => 'مالک جدید باید عضو فعال همین فضای کاری باشد.',
                ]);
            }

            $targetBelongsToTenant = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $newOwner->getKey())
                ->exists();

            if (! $targetBelongsToTenant) {
                throw ValidationException::withMessages([
                    'owner' => 'مالک جدید باید عضو فعال همین حساب باشد.',
                ]);
            }

            $ownerCount = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role', 'owner')
                ->where('status', 'active')
                ->count();

            if ($ownerCount !== 1) {
                throw ValidationException::withMessages([
                    'owner' => 'وضعیت مالکیت این فضا معتبر نیست؛ پیش از انتقال باید مالکیت بررسی شود.',
                ]);
            }

            $pending = WorkspaceOwnershipTransfer::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();

            foreach ($pending as $previous) {
                $previous->forceFill([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                ])->save();

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'workspace.ownership_transfer.cancelled',
                    (int) $previous->getKey(),
                );
            }

            $transfer = WorkspaceOwnershipTransfer::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'from_user_id' => $actor->getKey(),
                'to_user_id' => $newOwner->getKey(),
                'status' => 'pending',
                'expires_at' => now()->addDays(3),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.ownership_transfer.requested',
                (int) $transfer->getKey(),
                [
                    'from_user_id' => (int) $actor->getKey(),
                    'to_user_id' => (int) $newOwner->getKey(),
                ],
            );

            return $transfer;
        });
    }
}
