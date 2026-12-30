<?php

namespace App\Services\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Subscriptions\EntitlementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RespondToWorkspaceOwnershipTransfer
{
    public function __construct(
        private readonly RecordAuditEvent $auditEvents,
        private readonly EntitlementService $entitlements,
    ) {}

    public function execute(
        WorkspaceOwnershipTransfer $transfer,
        Tenant $tenant,
        User $recipient,
        bool $accept,
    ): void {
        if ($accept && $recipient->disabled_at !== null) {
            throw new AuthorizationException('An active account is required to accept Workspace ownership.');
        }

        $completed = DB::transaction(function () use ($transfer, $tenant, $recipient, $accept): bool {
            $candidate = WorkspaceOwnershipTransfer::withoutGlobalScopes()
                ->whereKey($transfer->getKey())
                ->where('tenant_id', $tenant->getKey())
                ->firstOrFail();

            $workspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($candidate->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedTransfer = WorkspaceOwnershipTransfer::withoutGlobalScopes()
                ->whereKey($candidate->getKey())
                ->where('tenant_id', $tenant->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedTransfer->to_user_id !== (int) $recipient->getKey()) {
                throw new AuthorizationException('Only the intended recipient can respond to this ownership transfer.');
            }

            if ($lockedTransfer->status !== 'pending') {
                throw ValidationException::withMessages([
                    'ownership' => 'این درخواست دیگر در انتظار پاسخ نیست.',
                ]);
            }

            // Refresh the recipient under a row lock after Workspace + transfer
            // locks, because the request's authenticated User object can be stale.
            $recipient = User::query()
                ->whereKey($recipient->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($accept && $recipient->disabled_at !== null) {
                throw new AuthorizationException('An active account is required to accept Workspace ownership.');
            }

            if (! $lockedTransfer->expires_at->isFuture()) {
                $lockedTransfer->forceFill([
                    'status' => 'expired',
                    'expired_at' => now(),
                ])->save();

                // Expiry is a system state transition, not an action by the
                // recipient. Keep it independent of the recipient's current
                // Tenant membership so revoked users cannot strand stale requests.
                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    null,
                    'workspace.ownership_transfer.expired',
                    (int) $lockedTransfer->getKey(),
                );

                return false;
            }

            if (! $accept) {
                $lockedTransfer->forceFill([
                    'status' => 'declined',
                    'declined_at' => now(),
                ])->save();

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $recipient,
                    'workspace.ownership_transfer.declined',
                    (int) $lockedTransfer->getKey(),
                );

                return true;
            }

            if ($workspace->isArchived()) {
                $lockedTransfer->forceFill([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                ])->save();

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $recipient,
                    'workspace.ownership_transfer.cancelled',
                    (int) $lockedTransfer->getKey(),
                );

                return false;
            }

            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);

            $memberships = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('user_id', [$lockedTransfer->from_user_id, $recipient->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            $currentOwner = $memberships->get($lockedTransfer->from_user_id);
            $newOwner = $memberships->get($recipient->getKey());

            $tenantMemberIds = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('status', 'active')
                ->whereIn('user_id', [$lockedTransfer->from_user_id, $recipient->getKey()])
                ->orderBy('user_id')
                ->lockForUpdate()
                ->pluck('user_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $senderStillBelongsToTenant = in_array((int) $lockedTransfer->from_user_id, $tenantMemberIds, true);
            $recipientStillBelongsToTenant = in_array((int) $recipient->getKey(), $tenantMemberIds, true);

            $ownerCount = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('role', 'owner')
                ->where('status', 'active')
                ->count();

            if (
                ! $senderStillBelongsToTenant
                || ! $recipientStillBelongsToTenant
                || ! $currentOwner
                || $currentOwner->role !== 'owner'
                || $currentOwner->status !== 'active'
                || ! $newOwner
                || $newOwner->status !== 'active'
                || $newOwner->role === 'owner'
                || $ownerCount !== 1
            ) {
                $lockedTransfer->forceFill([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                ])->save();

                // This is a system cancellation caused by a stale membership or
                // ownership invariant, not an authorized response by the recipient.
                // Keep the append-only audit event, but do not attribute it to a
                // Tenant member whose access has already been revoked.
                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    null,
                    'workspace.ownership_transfer.cancelled',
                    (int) $lockedTransfer->getKey(),
                );

                return false;
            }

            $timestamp = now();

            DB::table('workspace_user')
                ->where('id', $newOwner->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['role' => 'owner', 'updated_at' => $timestamp]);

            DB::table('workspace_user')
                ->where('id', $currentOwner->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['role' => 'manager', 'updated_at' => $timestamp]);

            $lockedTransfer->forceFill([
                'status' => 'accepted',
                'accepted_at' => $timestamp,
            ])->save();

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $recipient,
                'workspace.member.updated',
                (int) $recipient->getKey(),
                [
                    'before' => ['role' => $newOwner->role, 'status' => $newOwner->status],
                    'after' => ['role' => 'owner', 'status' => $newOwner->status],
                ],
            );
            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $recipient,
                'workspace.member.updated',
                (int) $lockedTransfer->from_user_id,
                [
                    'before' => ['role' => $currentOwner->role, 'status' => $currentOwner->status],
                    'after' => ['role' => 'manager', 'status' => $currentOwner->status],
                ],
            );
            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $recipient,
                'workspace.ownership_transfer.accepted',
                (int) $lockedTransfer->getKey(),
            );

            return true;
        });

        if (! $completed) {
            throw ValidationException::withMessages([
                'ownership' => 'این درخواست منقضی یا نامعتبر شده است و مالکیت تغییر نکرد.',
            ]);
        }
    }
}
