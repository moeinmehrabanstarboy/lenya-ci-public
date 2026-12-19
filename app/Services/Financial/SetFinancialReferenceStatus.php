<?php

namespace App\Services\Financial;

use App\Models\CostCenter;
use App\Models\FinancialCategory;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetFinancialReferenceStatus
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function setCategoryStatus(
        Workspace $workspace,
        FinancialCategory $category,
        User $actor,
        bool $isActive,
    ): FinancialCategory {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $category,
            $actor,
            $isActive,
        ): FinancialCategory {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
            $this->authorization->assertCanManageWorkspaceWide($lockedWorkspace, $tenant, $actor);

            $lockedCategory = FinancialCategory::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($category->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCategory->is_system && ! $isActive) {
                throw ValidationException::withMessages([
                    'category' => 'دسته‌بندی‌های پیش‌فرض سامانه قابل غیرفعال‌سازی نیستند.',
                ]);
            }

            if ($lockedCategory->is_active !== $isActive) {
                $before = $lockedCategory->is_active;
                $lockedCategory->update(['is_active' => $isActive]);

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'financial.category.status_changed',
                    (int) $lockedCategory->getKey(),
                    ['before' => $before, 'after' => $isActive],
                );
            }

            return $lockedCategory->refresh();
        });
    }

    public function setCostCenterStatus(
        Workspace $workspace,
        CostCenter $costCenter,
        User $actor,
        bool $isActive,
    ): CostCenter {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $costCenter,
            $actor,
            $isActive,
        ): CostCenter {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $lockedCostCenter = CostCenter::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($costCenter->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                $lockedCostCenter->branch_id === null ? null : (int) $lockedCostCenter->branch_id,
            );

            if ($lockedCostCenter->is_active !== $isActive) {
                $before = $lockedCostCenter->is_active;
                $lockedCostCenter->update(['is_active' => $isActive]);

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'financial.cost_center.status_changed',
                    (int) $lockedCostCenter->getKey(),
                    ['before' => $before, 'after' => $isActive],
                );
            }

            return $lockedCostCenter->refresh();
        });
    }
}
