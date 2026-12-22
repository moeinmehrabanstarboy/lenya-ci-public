<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

final class WarehouseImportAdapter implements ImportAdapter
{
    public function key(): string
    {
        return 'warehouses';
    }

    public function fields(): array
    {
        return [
            'name' => 'نام انبار',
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
            $errors['name'][] = 'نام انبار الزامی است و باید حداکثر ۱۸۰ نویسه باشد.';
        }

        $branchCode = trim((string) ($mapped['branch_code'] ?? ''));
        if ($branchCode !== '') {
            if (mb_strlen($branchCode) > 64) {
                $errors['branch_code'][] = 'کد شعبه نباید بیشتر از ۶۴ نویسه باشد.';
            } elseif (! DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $branchCode)
                ->where('status', 'active')
                ->exists()) {
                $errors['branch_code'][] = 'کد شعبه فعال و متعلق به همین Workspace پیدا نشد.';
            }
        }

        return $errors;
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        $branchId = null;
        $branchCode = trim((string) ($mapped['branch_code'] ?? ''));

        if ($branchCode !== '') {
            $branchId = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $branchCode)
                ->where('status', 'active')
                ->value('id');

            if ($branchId === null) {
                return null;
            }
        }

        $query = DB::table('operations_warehouses')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('name', trim((string) $mapped['name']));

        return $branchId === null
            ? $query->whereNull('branch_id')->first()
            : $query->where('branch_id', (int) $branchId)->first();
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
        if ($duplicate !== null) {
            if ((string) $duplicate->status !== 'active') {
                return [
                    'status' => 'rejected',
                    'resource_id' => (int) $duplicate->id,
                    'errors' => ['status' => ['انبار هم‌نام در این محدوده غیرفعال است؛ فعال‌سازی آن باید از مدیریت انبار انجام شود.']],
                ];
            }

            if ($duplicatePolicy === 'reject') {
                return [
                    'status' => 'rejected',
                    'resource_id' => (int) $duplicate->id,
                    'errors' => ['duplicate' => ['انبار با همین نام و محدوده شعبه از قبل وجود دارد.']],
                ];
            }

            // The import contract only carries the immutable warehouse name
            // and branch scope. Re-applying it cannot safely alter a warehouse
            // with stock/order/transfer history; skip both skip and update.
            return [
                'status' => 'skipped',
                'resource_id' => (int) $duplicate->id,
                'errors' => [],
            ];
        }

        $branchId = null;
        $branchCode = trim((string) ($mapped['branch_code'] ?? ''));

        if ($branchCode !== '') {
            $tenantId = (int) app(CurrentTenant::class)->require()->getKey();
            $branchId = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $branchCode)
                ->where('status', 'active')
                ->value('id');

            if ($branchId === null) {
                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => ['branch_code' => ['شعبه هنگام پردازش تغییر کرده است؛ Dry Run را دوباره اجرا کنید.']],
                ];
            }
        }

        $id = $operations->storeWarehouse($workspaceId, $actor, [
            'name' => trim((string) $mapped['name']),
            'branch_id' => $branchId === null ? null : (int) $branchId,
        ]);

        return [
            'status' => 'imported',
            'resource_id' => $id,
            'errors' => [],
        ];
    }
}
