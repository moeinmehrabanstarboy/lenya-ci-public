<?php

namespace App\Services\DataExchange;

use App\Models\FinancialCategory;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class FinancialCategoryImportAdapter implements ImportAdapter, PermissionAwareImportAdapter
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CreateFinancialCategory $createCategory,
    ) {}

    public function requiredPermission(): string
    {
        return 'finance.manage';
    }

    public function key(): string
    {
        return 'financial_categories';
    }

    public function fields(): array
    {
        return [
            'type' => 'نوع دسته (income/expense)',
            'name' => 'نام دسته مالی',
            'icon' => 'نام آیکون (اختیاری)',
            'color' => 'رنگ HEX (اختیاری)',
        ];
    }

    public function requiredFields(): array
    {
        return ['type', 'name'];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        $type = trim((string) ($mapped['type'] ?? ''));
        $name = trim((string) ($mapped['name'] ?? ''));

        if (! in_array($type, FinancialCategory::TYPES, true)) {
            $errors['type'][] = 'نوع دسته مالی باید income یا expense باشد.';
        }

        if ($name === '' || mb_strlen($name) > 180) {
            $errors['name'][] = 'نام دسته مالی الزامی است و باید حداکثر ۱۸۰ نویسه باشد.';
        }

        if (filled($mapped['icon'] ?? null) && mb_strlen((string) $mapped['icon']) > 40) {
            $errors['icon'][] = 'نام آیکون نباید بیشتر از ۴۰ نویسه باشد.';
        }

        if (filled($mapped['color'] ?? null)
            && preg_match('/^#[0-9A-Fa-f]{6}$/D', trim((string) $mapped['color'])) !== 1) {
            $errors['color'][] = 'رنگ باید با قالب HEX شش‌رقمی وارد شود.';
        }

        if (! DB::table('workspaces')
            ->where('tenant_id', $tenantId)
            ->where('id', $workspaceId)
            ->exists()) {
            $errors['workspace'][] = 'فضای کاری واردشده متعلق به این حساب نیست.';
        }

        return $errors;
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        return DB::table('financial_categories')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('type', trim((string) ($mapped['type'] ?? '')))
            ->whereRaw('LOWER(name) = ?', [Str::lower(trim((string) ($mapped['name'] ?? '')))])
            ->first();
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
        return DB::transaction(function () use (
            $workspaceId,
            $actor,
            $mapped,
            $duplicatePolicy,
        ): array {
            $tenant = $this->currentTenant->require();
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspaceId)
                ->lockForUpdate()
                ->firstOrFail();

            // Re-read after locking the Workspace: Dry Run duplicate results
            // are informational and may be stale by the time a row is applied.
            $currentDuplicate = DB::table('financial_categories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('type', trim((string) $mapped['type']))
                ->whereRaw('LOWER(name) = ?', [Str::lower(trim((string) $mapped['name']))])
                ->lockForUpdate()
                ->first();

            if ($currentDuplicate !== null) {
                if ($duplicatePolicy === 'skip') {
                    return [
                        'status' => 'skipped',
                        'resource_id' => (int) $currentDuplicate->id,
                        'errors' => [],
                    ];
                }

                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => [
                        'duplicate' => ['دسته مالی تکراری است؛ به‌روزرسانی دسته موجود از مسیر ورود داده مجاز نیست.'],
                    ],
                ];
            }

            $category = $this->createCategory->execute(
                $workspace,
                $actor,
                trim((string) $mapped['type']),
                trim((string) $mapped['name']),
                filled($mapped['icon'] ?? null) ? trim((string) $mapped['icon']) : 'shapes',
                filled($mapped['color'] ?? null) ? strtoupper(trim((string) $mapped['color'])) : '#64748B',
            );

            return [
                'status' => 'imported',
                'resource_id' => (int) $category->getKey(),
                'errors' => [],
            ];
        }, attempts: 1);
    }
}
