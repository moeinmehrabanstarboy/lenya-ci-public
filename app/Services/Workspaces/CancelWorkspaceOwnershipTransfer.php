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

class CancelWorkspaceOwnershipTransfer
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(
        Workspace $workspace,
        WorkspaceOwnershipTransfer $transfer,
        Tenant $tenant,
        User $actor,
    ): void {
        DB::transaction(function () use ($workspace, $transfer, $tenant, $actor): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $actor->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($membership && $membership->role === 'owner' && $membership->status === 'active', 403);

            $lockedTransfer = WorkspaceOwnershipTransfer::withoutGlobalScopes()
                ->whereKey($transfer->getKey())
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTransfer->status !== 'pending') {
                throw ValidationException::withMessages([
                    'ownership' => 'این درخواست دیگر در انتظار پاسخ نیست.',
                ]);
            }

            $lockedTransfer->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ])->save();

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'workspace.ownership_transfer.cancelled',
                (int) $lockedTransfer->getKey(),
            );
        });
    }
}
