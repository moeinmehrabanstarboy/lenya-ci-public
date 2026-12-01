<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Models\Organization;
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
                $user,
                true,
            );

            $organization = Organization::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedBranch = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('organization_id', $organization->getKey())
                ->whereKey($branch->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBranch->is_main) {
                throw ValidationException::withMessages([
                    'branch' => 'The main branch cannot be deleted.',
                ]);
            }

            $referencingTables = [
                'financial_accounts',
                'financial_budgets',
                'ledger_entries',
                'cost_centers',
                'operations_warehouses',
                'operations_cash_shifts',
                'restaurant_dining_areas',
                'restaurant_orders',
                'gaming_stations',
            ];

            foreach ($referencingTables as $table) {
                $hasReferences = DB::table($table)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->exists();

                if ($hasReferences) {
                    throw ValidationException::withMessages([
                        'branch' => 'این شعبه دارای سوابق مالی یا عملیاتی وابسته است؛ به‌جای حذف، آن را غیرفعال کنید.',
                    ]);
                }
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
