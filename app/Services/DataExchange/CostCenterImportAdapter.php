<?php

namespace App\Services\DataExchange;

use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateCostCenter;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CostCenterImportAdapter implements ImportAdapter, PermissionAwareImportAdapter
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CreateCostCenter $createCostCenter,
    ) {}

    public function requiredPermission(): string
    {
        return 'finance.manage';
    }

    public function key(): string
    {
        return 'cost_centers';
    }

    public function fields(): array
    {
        return [
            'name' => 'نام مرکز هزینه',
            'branch_code' => 'کد شعبه (اختیاری)',
        ];
    }

    public function requiredFields(): array
    {
        return ['name'];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        $name = trim((string) ($mapped['name'] ?? ''));

        if ($name === '' || mb_strlen($name) > 180) {
            $errors['name'][] = 'نام مرکز هزینه الزامی و حداکثر ۱۸۰ نویسه است.';
        }

        if (filled($mapped['branch_code'] ?? null)) {
            $branchCode = trim((string) $mapped['branch_code']);
            if (mb_strlen($branchCode) > 64 || ! Branch::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $branchCode)
                ->where('status', 'active')
                ->exists()) {
                $errors['branch_code'][] = 'کد شعبه باید به یک شعبه فعال در همین Workspace اشاره کند.';
            }
        }

        return $errors;
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        $branchId = $this->branchIdForCode(
            $tenantId,
            $workspaceId,
            filled($mapped['branch_code'] ?? null) ? trim((string) $mapped['branch_code']) : null,
        );

        $query = CostCenter::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereRaw('LOWER(name) = ?', [Str::lower(trim((string) ($mapped['name'] ?? '')))]);

        if ($branchId === null) {
            $query->whereNull('branch_id');
        } else {
            $query->where('branch_id', $branchId);
        }

        return $query->first();
    }

    public function importRow(
        SharedOperationsService $operations,
        int $workspaceId,
        User $actor,
        array $mapped,
        ?object $duplicate,
        string $duplicatePolicy,
        string $idempotencyKey,
    ): array {
        return DB::transaction(function () use ($workspaceId, $actor, $mapped, $duplicatePolicy): array {
            $tenant = $this->currentTenant->require();
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspaceId)
                ->lockForUpdate()
                ->firstOrFail();

            $branchCode = filled($mapped['branch_code'] ?? null)
                ? trim((string) $mapped['branch_code'])
                : null;
            $branchId = $this->branchIdForCode(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $branchCode,
                true,
            );

            // Dry Run results can be stale. Re-read under the Workspace lock.
            $duplicateQuery = CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereRaw('LOWER(name) = ?', [Str::lower(trim((string) $mapped['name']))]);
            if ($branchId === null) {
                $duplicateQuery->whereNull('branch_id');
            } else {
                $duplicateQuery->where('branch_id', $branchId);
            }
            $currentDuplicate = $duplicateQuery->lockForUpdate()->first();

            if ($currentDuplicate !== null) {
                if ($duplicatePolicy === 'skip') {
                    return [
                        'status' => 'skipped',
                        'resource_id' => (int) $currentDuplicate->getKey(),
                        'errors' => [],
                    ];
                }

                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => [
                        'duplicate' => ['مرکز هزینه با همین نام و محدوده شعبه از قبل وجود دارد؛ به‌روزرسانی از مسیر Import مجاز نیست.'],
                    ],
                ];
            }

            $costCenter = $this->createCostCenter->execute(
                $workspace,
                $actor,
                trim((string) $mapped['name']),
                $branchId,
            );

            return [
                'status' => 'imported',
                'resource_id' => (int) $costCenter->getKey(),
                'errors' => [],
            ];
        }, attempts: 1);
    }

    private function branchIdForCode(
        int $tenantId,
        int $workspaceId,
        ?string $branchCode,
        bool $lock = false,
    ): ?int {
        if ($branchCode === null) {
            return null;
        }

        $query = Branch::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('code', $branchCode)
            ->where('status', 'active');

        if ($lock) {
            $query->lockForUpdate();
        }

        $branch = $query->first();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'branch_code' => ['کد شعبه دیگر فعال یا متعلق به همین Workspace نیست.'],
            ]);
        }

        return (int) $branch->getKey();
    }
}
