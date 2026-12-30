<?php

namespace App\Services\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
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
        if ($newOwner->disabled_at !== null) {
            throw ValidationException::withMessages([
                'owner' => 'مالک جدید باید حساب فعالی داشته باشد.',
            ]);
        }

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

            // Re-read the target after locking the Workspace so a stale route-model
            // instance cannot create a transfer to an account disabled mid-request.
            $newOwner = User::query()
                ->whereKey($newOwner->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($newOwner->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'owner' => 'مالک جدید باید حساب فعالی داشته باشد.',
                ]);
            }

            $memberships = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('user_id', [$actor->getKey(), $newOwner->getKey()])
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
                ->where('status', 'active')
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
