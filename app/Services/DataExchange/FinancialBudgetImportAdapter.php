<?php

namespace App\Services\DataExchange;

use App\Models\Branch;
use App\Models\FinancialCategory;
use App\Models\FinancialBudget;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class FinancialBudgetImportAdapter implements ImportAdapter, PermissionAwareImportAdapter
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CreateFinancialBudget $createBudget,
    ) {}

    public function requiredPermission(): string
    {
        return 'finance.manage';
    }

    public function key(): string
    {
        return 'financial_budgets';
    }

    public function fields(): array
    {
        return [
            'name' => 'نام بودجه',
            'category_name' => 'نام دسته هزینه',
            'branch_code' => 'کد شعبه (اختیاری)',
            'currency' => 'ارز سه‌حرفی',
            'target_amount' => 'سقف بودجه',
            'starts_on' => 'شروع دوره (YYYY-MM-DD)',
            'ends_on' => 'پایان دوره (YYYY-MM-DD)',
        ];
    }

    public function requiredFields(): array
    {
        return ['name', 'category_name', 'currency', 'target_amount', 'starts_on', 'ends_on'];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        $name = trim((string) ($mapped['name'] ?? ''));
        $categoryName = trim((string) ($mapped['category_name'] ?? ''));
        $currency = strtoupper(trim((string) ($mapped['currency'] ?? '')));
        $amount = trim((string) ($mapped['target_amount'] ?? ''));

        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'][] = 'نام بودجه الزامی و حداکثر ۱۲۰ نویسه است.';
        }

        if ($categoryName === '' || mb_strlen($categoryName) > 180) {
            $errors['category_name'][] = 'نام دسته هزینه الزامی و حداکثر ۱۸۰ نویسه است.';
        } elseif (! FinancialCategory::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('type', 'expense')
            ->where('is_active', true)
            ->whereRaw('LOWER(name) = ?', [Str::lower($categoryName)])
            ->exists()) {
            $errors['category_name'][] = 'دسته هزینه فعال با این نام در Workspace پیدا نشد؛ ابتدا دسته را وارد کنید.';
        }

        if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            $errors['currency'][] = 'واحد پول باید یک کد سه‌حرفی باشد.';
        }

        if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D', $amount) !== 1
            || preg_match('/[1-9]/', $amount) !== 1) {
            $errors['target_amount'][] = 'سقف بودجه باید عددی مثبت با حداکثر چهار رقم اعشار باشد.';
        }

        $start = $this->validDate($mapped['starts_on'] ?? null);
        $end = $this->validDate($mapped['ends_on'] ?? null);
        if ($start === null) {
            $errors['starts_on'][] = 'تاریخ شروع باید یک تاریخ واقعی با قالب YYYY-MM-DD باشد.';
        }
        if ($end === null) {
            $errors['ends_on'][] = 'تاریخ پایان باید یک تاریخ واقعی با قالب YYYY-MM-DD باشد.';
        } elseif ($start !== null && $end < $start) {
            $errors['ends_on'][] = 'تاریخ پایان نمی‌تواند پیش از تاریخ شروع باشد.';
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
        $category = $this->categoryForName($tenantId, $workspaceId, (string) ($mapped['category_name'] ?? ''));
        $branchId = $this->branchIdForCode(
            $tenantId,
            $workspaceId,
            filled($mapped['branch_code'] ?? null) ? trim((string) $mapped['branch_code']) : null,
        );
        $start = $this->validDate($mapped['starts_on'] ?? null);
        $end = $this->validDate($mapped['ends_on'] ?? null);

        if ($category === null || $start === null || $end === null) {
            return null;
        }

        return $this->overlappingBudgetQuery(
            $tenantId,
            $workspaceId,
            (int) $category->id,
            strtoupper(trim((string) ($mapped['currency'] ?? ''))),
            $branchId,
            $start,
            $end,
        )->first();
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

            $category = $this->categoryForName(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                trim((string) $mapped['category_name']),
                true,
            );
            if ($category === null) {
                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => ['category_name' => ['دسته هزینه فعال در Workspace پیدا نشد.']],
                ];
            }

            $branchCode = filled($mapped['branch_code'] ?? null)
                ? trim((string) $mapped['branch_code'])
                : null;
            $branchId = $this->branchIdForCode(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $branchCode,
                true,
            );
            $start = $this->validDate($mapped['starts_on'] ?? null);
            $end = $this->validDate($mapped['ends_on'] ?? null);
            if ($start === null || $end === null || $end < $start) {
                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => ['period' => ['بازه بودجه هنگام اعمال معتبر نیست.']],
                ];
            }

            // Re-evaluate the overlap after locking the Workspace. Dry Run
            // duplicates cannot be trusted as final state in a concurrent import.
            $currentDuplicate = $this->overlappingBudgetQuery(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $category->getKey(),
                strtoupper(trim((string) $mapped['currency'])),
                $branchId,
                $start,
                $end,
            )->lockForUpdate()->first();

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
                        'duplicate' => ['برای این دسته، ارز و محدوده شعبه، بودجه فعالی با دوره هم‌پوشان وجود دارد؛ به‌روزرسانی خودکار مجاز نیست.'],
                    ],
                ];
            }

            $budget = $this->createBudget->execute($workspace, $actor, [
                'category_id' => (int) $category->getKey(),
                'branch_id' => $branchId,
                'name' => trim((string) $mapped['name']),
                'target_amount' => trim((string) $mapped['target_amount']),
                'currency' => strtoupper(trim((string) $mapped['currency'])),
                'starts_on' => $start,
                'ends_on' => $end,
            ]);

            return [
                'status' => 'imported',
                'resource_id' => (int) $budget->getKey(),
                'errors' => [],
            ];
        }, attempts: 1);
    }

    private function categoryForName(
        int $tenantId,
        int $workspaceId,
        string $name,
        bool $lock = false,
    ): ?FinancialCategory {
        $query = FinancialCategory::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('type', 'expense')
            ->where('is_active', true)
            ->whereRaw('LOWER(name) = ?', [Str::lower(trim($name))]);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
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
            throw \Illuminate\Validation\ValidationException::withMessages([
                'branch_code' => ['کد شعبه دیگر فعال یا متعلق به همین Workspace نیست.'],
            ]);
        }

        return (int) $branch->getKey();
    }

    private function overlappingBudgetQuery(
        int $tenantId,
        int $workspaceId,
        int $categoryId,
        string $currency,
        ?int $branchId,
        string $start,
        string $end,
    ): \Illuminate\Database\Eloquent\Builder {
        $query = FinancialBudget::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('category_id', $categoryId)
            ->where('currency', $currency)
            ->where('is_active', true)
            ->whereDate('starts_on', '<=', $end)
            ->whereDate('ends_on', '>=', $start);

        if ($branchId === null) {
            $query->whereNull('branch_id');
        } else {
            $query->where('branch_id', $branchId);
        }

        return $query;
    }

    private function validDate(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d') === $value ? $date->toDateString() : null;
    }
}
