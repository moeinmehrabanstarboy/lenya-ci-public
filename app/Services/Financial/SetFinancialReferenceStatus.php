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

    public static function financialCategoryRevisionFingerprint(FinancialCategory $category): string
    {
        return hash('sha256', json_encode([
            'id' => (int) $category->getKey(),
            'name' => (string) $category->name,
            'type' => (string) $category->type,
            'parent_id' => $category->parent_id === null ? null : (int) $category->parent_id,
            'is_system' => (bool) $category->is_system,
            'is_active' => (bool) $category->is_active,
            'updated_at' => (string) $category->getRawOriginal('updated_at'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function setCategoryStatus(
        Workspace $workspace,
        FinancialCategory $category,
        User $actor,
        bool $isActive,
        ?string $expectedRevision = null,
    ): FinancialCategory {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $category,
            $actor,
            $isActive,
            $expectedRevision,
        ): FinancialCategory {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
            $this->authorization->assertCanManageWorkspaceWide($lockedWorkspace, $tenant, $actor);

            $lockedCategory = FinancialCategory::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($category->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($expectedRevision !== null) {
                if (preg_match('/^[a-f0-9]{64}$/', $expectedRevision) !== 1
                    || ! hash_equals(
                        self::financialCategoryRevisionFingerprint($lockedCategory),
                        $expectedRevision,
                    )) {
                    throw ValidationException::withMessages([
                        'expected_revision' => 'اطلاعات دسته‌بندی پس از پیش‌نمایش تغییر کرده است؛ فهرست را دوباره بخوانید.',
                    ]);
                }
            }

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

    public static function costCenterRevisionFingerprint(CostCenter $costCenter): string
    {
        return hash('sha256', json_encode([
            'id' => (int) $costCenter->getKey(),
            'code' => (string) $costCenter->code,
            'name' => (string) $costCenter->name,
            'branch_id' => $costCenter->branch_id === null ? null : (int) $costCenter->branch_id,
            'is_active' => (bool) $costCenter->is_active,
            'updated_at' => (string) $costCenter->getRawOriginal('updated_at'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function setCostCenterStatus(
        Workspace $workspace,
        CostCenter $costCenter,
        User $actor,
        bool $isActive,
        ?string $expectedRevision = null,
    ): CostCenter {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $costCenter,
            $actor,
            $isActive,
            $expectedRevision,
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

            if ($expectedRevision !== null) {
                if (preg_match('/^[a-f0-9]{64}$/', $expectedRevision) !== 1
                    || ! hash_equals(
                        self::costCenterRevisionFingerprint($lockedCostCenter),
                        $expectedRevision,
                    )) {
                    throw ValidationException::withMessages([
                        'expected_revision' => 'اطلاعات مرکز هزینه پس از پیش‌نمایش تغییر کرده است؛ فهرست را دوباره بخوانید.',
                    ]);
                }
            }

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

    public function renameCostCenter(
        Workspace $workspace,
        CostCenter $costCenter,
        User $actor,
        string $name,
        string $expectedRevision,
    ): CostCenter {
        $tenant = $this->currentTenant->require();
        $name = trim($name);

        if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
            throw ValidationException::withMessages([
                'name' => 'نام مرکز هزینه باید بین ۱ تا ۱۲۰ نویسه باشد.',
            ]);
        }

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $costCenter,
            $actor,
            $name,
            $expectedRevision,
        ): CostCenter {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $lockedCostCenter = CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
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

            if (preg_match('/^[a-f0-9]{64}$/D', $expectedRevision) !== 1
                || ! hash_equals(
                    self::costCenterRevisionFingerprint($lockedCostCenter),
                    $expectedRevision,
                )) {
                throw ValidationException::withMessages([
                    'expected_revision' => 'اطلاعات مرکز هزینه پس از پیش‌نمایش تغییر کرده است؛ فهرست را دوباره بخوانید.',
                ]);
            }

            if (! hash_equals((string) $lockedCostCenter->name, $name)) {
                $before = (string) $lockedCostCenter->name;
                $lockedCostCenter->update(['name' => $name]);

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'financial.cost_center.renamed',
                    (int) $lockedCostCenter->getKey(),
                    ['name_before' => $before, 'name_after' => $name],
                );
            }

            return $lockedCostCenter->refresh();
        });
    }

}
