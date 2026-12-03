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

    public function execute(Branch $branch, User $user, ?int $replacementBranchId = null): void
    {
        $tenant = $this->currentTenant->require();

        DB::transaction(function () use ($branch, $tenant, $user, $replacementBranchId): void {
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
                'branches.manage',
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
                if ($replacementBranchId === null || $replacementBranchId === (int) $lockedBranch->getKey()) {
                    throw ValidationException::withMessages([
                        'replacement_branch_id' => 'برای حذف شعبه اصلی، ابتدا یک شعبه فعال دیگر را به‌عنوان جایگزین انتخاب کنید.',
                    ]);
                }

                $replacementBranch = Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('organization_id', $organization->getKey())
                    ->where('status', 'active')
                    ->whereKey($replacementBranchId)
                    ->lockForUpdate()
                    ->first();

                if (! $replacementBranch) {
                    throw ValidationException::withMessages([
                        'replacement_branch_id' => 'شعبه جایگزین باید فعال و متعلق به همین سازمان باشد.',
                    ]);
                }

                $lockedBranch->is_main = false;
                $lockedBranch->save();

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $user,
                    'workspace.branch.updated',
                    (int) $lockedBranch->getKey(),
                    [
                        'before' => ['status' => $lockedBranch->status, 'is_main' => true],
                        'after' => ['status' => $lockedBranch->status, 'is_main' => false],
                        'changed_fields' => ['is_main'],
                    ],
                );

                $replacementBefore = [
                    'status' => $replacementBranch->status,
                    'is_main' => $replacementBranch->is_main,
                ];

                $replacementBranch->is_main = true;
                $replacementBranch->save();

                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $user,
                    'workspace.branch.updated',
                    (int) $replacementBranch->getKey(),
                    [
                        'before' => $replacementBefore,
                        'after' => [
                            'status' => $replacementBranch->status,
                            'is_main' => $replacementBranch->is_main,
                        ],
                        'changed_fields' => ['is_main'],
                    ],
                );
            }

            $referencingTables = [
                'branch_memberships',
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

            $hasTransferHistory = DB::table('branch_operation_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where(function ($query) use ($lockedBranch): void {
                    $query->where('source_branch_id', $lockedBranch->getKey())
                        ->orWhere('destination_branch_id', $lockedBranch->getKey());
                })
                ->exists();

            if ($hasTransferHistory) {
                throw ValidationException::withMessages([
                    'branch' => 'این شعبه دارای تاریخچه انتقال بین شعب است؛ برای حفظ سوابق، آن را غیرفعال کنید.',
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
