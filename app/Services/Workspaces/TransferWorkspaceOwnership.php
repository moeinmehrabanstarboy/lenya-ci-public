<?php

namespace App\Services\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferWorkspaceOwnership
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        User $newOwner,
    ): void {
        if ((int) $actor->getKey() === (int) $newOwner->getKey()) {
            throw ValidationException::withMessages([
                'owner' => 'مالک فعلی از قبل مالک این فضای کاری است.',
            ]);
        }

        DB::transaction(function () use ($workspace, $tenant, $actor, $newOwner): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $actor,
            );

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
                abort(403, 'Only the active workspace owner can transfer ownership.');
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

            $ownerCount = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('role', 'owner')
                ->count();

            if ($ownerCount !== 1) {
                throw ValidationException::withMessages([
                    'owner' => 'وضعیت مالکیت این فضا معتبر نیست؛ پیش از انتقال باید مالکیت بررسی شود.',
                ]);
            }

            $timestamp = now();

            DB::table('workspace_user')
                ->where('id', $targetMembership->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->update([
                    'role' => 'owner',
                    'updated_at' => $timestamp,
                ]);

            DB::table('workspace_user')
                ->where('id', $currentMembership->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->update([
                    'role' => 'manager',
                    'updated_at' => $timestamp,
                ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.member.updated',
                (int) $newOwner->getKey(),
                [
                    'before' => [
                        'role' => $targetMembership->role,
                        'status' => $targetMembership->status,
                    ],
                    'after' => [
                        'role' => 'owner',
                        'status' => $targetMembership->status,
                    ],
                ],
            );

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.member.updated',
                (int) $actor->getKey(),
                [
                    'before' => [
                        'role' => $currentMembership->role,
                        'status' => $currentMembership->status,
                    ],
                    'after' => [
                        'role' => 'manager',
                        'status' => $currentMembership->status,
                    ],
                ],
            );
        });
    }
}
