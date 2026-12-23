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

            if (! $lockedTransfer->expires_at->isFuture()) {
                $lockedTransfer->forceFill([
                    'status' => 'expired',
                    'expired_at' => now(),
                ])->save();

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $recipient,
                    'workspace.ownership_transfer.expired',
                    (int) $lockedTransfer->getKey(),
                );

                return false;
            }

            // Lock both account rows and Tenant membership rows in stable order
            // before either recipient response. A disabled or Tenant-suspended
            // recipient cannot mutate the transfer by declining it.
            $accounts = User::query()
                ->whereIn('id', [$lockedTransfer->from_user_id, $recipient->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $tenantMemberships = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('user_id', [$lockedTransfer->from_user_id, $recipient->getKey()])
                ->orderBy('user_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            $recipientAccount = $accounts->get($recipient->getKey());
            $recipientTenantMembership = $tenantMemberships->get($recipient->getKey());

            if (! $accept && (
                ! $recipientAccount
                || $recipientAccount->disabled_at !== null
                || ! $recipientTenantMembership
                || $recipientTenantMembership->status !== 'active'
            )) {
                throw new AuthorizationException('An enabled account with active Tenant membership is required to decline an ownership transfer.');
            }

            if (! $accept) {
                $lockedTransfer->forceFill([
                    'status' => 'declined',
                    'declined_at' => now(),
                ])->save();

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $recipientAccount,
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

            $senderAccount = $accounts->get($lockedTransfer->from_user_id);
            $senderTenantMembership = $tenantMemberships->get($lockedTransfer->from_user_id);

            if (
                ! $senderAccount || $senderAccount->disabled_at !== null
                || ! $recipientAccount || $recipientAccount->disabled_at !== null
                || ! $senderTenantMembership || $senderTenantMembership->status !== 'active'
                || ! $recipientTenantMembership || $recipientTenantMembership->status !== 'active'
            ) {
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

            $ownerCount = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('role', 'owner')
                ->where('status', 'active')
                ->count();

            if (
                ! $currentOwner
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

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $recipient,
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

            // Mark the transfer accepted only after the recipient has become an
            // active owner. The database guard permits the former owner to be
            // demoted only after this verified transition, in this transaction.
            $lockedTransfer->forceFill([
                'status' => 'accepted',
                'accepted_at' => $timestamp,
            ])->save();

            DB::table('workspace_user')
                ->where('id', $currentOwner->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['role' => 'manager', 'updated_at' => $timestamp]);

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
