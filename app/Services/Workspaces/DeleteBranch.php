<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteBranch
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(Branch $branch, User $user): void
    {
        $tenant = $this->currentTenant->require();

        DB::transaction(function () use ($branch, $tenant, $user): void {
            // Use the same parent-first lock order as create and update.
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($branch->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $workspace,
                $tenant,
                $user
                $user,
                true,
            );

            $lockedBranch = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($branch->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBranch->is_main) {
                throw ValidationException::withMessages([
                    'branch' => 'The main branch cannot be deleted.',
                ]);
            }

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $user,
                'workspace.branch.deleted',
                (int) $lockedBranch->getKey(),
                [
                    'status' => $lockedBranch->status,
                    'is_main' => $lockedBranch->is_main,
                ],
            );

            $lockedBranch->delete();
        });
    }
}
