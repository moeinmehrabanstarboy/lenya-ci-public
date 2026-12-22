<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class CostCentersExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'cost_centers';
    }

    public function label(): string
    {
        return 'مراکز هزینه و محدوده شعبه';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'code' => 'کد مرکز هزینه',
            'name' => 'نام مرکز هزینه',
            'branch_code' => 'کد شعبه',
            'branch_name' => 'نام شعبه',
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

        $query = DB::table('cost_centers as centers')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'centers.branch_id')
                    ->on('branches.tenant_id', '=', 'centers.tenant_id')
                    ->on('branches.workspace_id', '=', 'centers.workspace_id');
            })
            ->where('centers.tenant_id', $tenantId)
            ->where('centers.workspace_id', $workspaceId)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('centers.branch_id', $allowedBranchIds),
            )
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('centers.branch_id', (int) $filters['branch_id']),
            )
            ->when(
                isset($filters['is_active']) && $filters['is_active'] !== '',
                fn ($builder) => $builder->where('centers.is_active', (bool) $filters['is_active']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('centers.code', 'like', $search)
                        ->orWhere('centers.name', 'like', $search)
                        ->orWhere('branches.code', 'like', $search)
                        ->orWhere('branches.name', 'like', $search);
                });
            })
            ->orderBy('centers.id')
            ->select([
                'centers.code',
                'centers.name',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'centers.is_active',
                'centers.created_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'branch_code' => $row->branch_code,
                'branch_name' => $row->branch_name,
                'is_active' => (bool) $row->is_active ? 1 : 0,
                'created_at' => (string) $row->created_at,
            ];
        }
    }
}
