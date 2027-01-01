<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class FinancialBudgetsExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'financial_budgets';
    }

    public function label(): string
    {
        return 'بودجه‌های مالی و دوره اعتبار';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'name' => 'نام بودجه',
            'category_type' => 'نوع دسته',
            'category_name' => 'دسته هزینه',
            'branch_code' => 'کد شعبه',
            'branch_name' => 'نام شعبه',
            'currency' => 'ارز',
            'target_amount' => 'سقف بودجه',
            'starts_on' => 'شروع دوره',
            'ends_on' => 'پایان دوره',
            'is_active' => 'فعال',
            'created_at' => 'تاریخ ثبت',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        if ($allowedBranchIds !== null && $allowedBranchIds === []) {
            return [];
        }

        $query = DB::table('financial_budgets as budgets')
            ->join('financial_categories as categories', function ($join): void {
                $join->on('categories.id', '=', 'budgets.category_id')
                    ->on('categories.tenant_id', '=', 'budgets.tenant_id')
                    ->on('categories.workspace_id', '=', 'budgets.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'budgets.branch_id')
                    ->on('branches.tenant_id', '=', 'budgets.tenant_id')
                    ->on('branches.workspace_id', '=', 'budgets.workspace_id');
            })
            ->where('budgets.tenant_id', $tenantId)
            ->where('budgets.workspace_id', $workspaceId)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('budgets.branch_id', $allowedBranchIds),
            )
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('budgets.branch_id', (int) $filters['branch_id']),
            )
            ->when(
                isset($filters['is_active']) && $filters['is_active'] !== '',
                fn ($builder) => $builder->where('budgets.is_active', (bool) $filters['is_active']),
            )
            ->when(
                filled($filters['currency'] ?? null),
                fn ($builder) => $builder->where('budgets.currency', strtoupper(trim((string) $filters['currency']))),
            )
            ->when(
                filled($filters['category_name'] ?? null),
                fn ($builder) => $builder->where('categories.name', trim((string) $filters['category_name'])),
            )
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('budgets.ends_on', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('budgets.starts_on', '<=', $filters['to']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('budgets.name', 'like', $search)
                        ->orWhere('categories.name', 'like', $search)
                        ->orWhere('branches.name', 'like', $search)
                        ->orWhere('branches.code', 'like', $search);
                });
            })
            ->orderBy('budgets.starts_on')
            ->orderBy('budgets.id')
            ->select([
                'budgets.name',
                'categories.type as category_type',
                'categories.name as category_name',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'budgets.currency',
                'budgets.target_amount',
                'budgets.starts_on',
                'budgets.ends_on',
                'budgets.is_active',
                'budgets.created_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'name' => (string) $row->name,
                'category_type' => (string) $row->category_type,
                'category_name' => (string) $row->category_name,
                'branch_code' => $row->branch_code,
                'branch_name' => $row->branch_name,
                'currency' => strtoupper((string) $row->currency),
                'target_amount' => (string) $row->target_amount,
                'starts_on' => (string) $row->starts_on,
                'ends_on' => (string) $row->ends_on,
                'is_active' => (bool) $row->is_active ? 1 : 0,
                'created_at' => (string) $row->created_at,
            ];
        }
    }
}
