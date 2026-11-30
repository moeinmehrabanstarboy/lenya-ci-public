<?php

namespace App\Services\Financial;

use App\Models\CostCenter;
use App\Models\FinancialCategory;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

class SetFinancialReferenceStatus
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {
    }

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

            $lockedCategory = FinancialCategory::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($category->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCategory->is_active !== $isActive) {
                $lockedCategory->update(['is_active' => $isActive]);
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

            if ($lockedCostCenter->is_active !== $isActive) {
                $lockedCostCenter->update(['is_active' => $isActive]);
            }

            return $lockedCostCenter->refresh();
        });
    }
}
