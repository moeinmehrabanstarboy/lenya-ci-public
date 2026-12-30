<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class WarehousesExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'warehouses';
    }

    public function label(): string
    {
        return 'انبارها و کدهای اتصال';
    }

    public function permission(): string
    {
        return 'operations.view';
    }

    public function columns(): array
    {
        return [
            'code' => 'کد انبار',
            'name' => 'نام انبار',
            'branch_code' => 'کد شعبه',
            'branch_name' => 'شعبه',
            'status' => 'وضعیت',
            'created_at' => 'تاریخ ثبت',
        ];
    }

    public function rows(int $tenantId, int $workspaceId, array $filters, ?array $allowedBranchIds): iterable
    {
        $query = DB::table('operations_warehouses as warehouses')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'warehouses.branch_id')
                    ->on('branches.tenant_id', '=', 'warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'warehouses.workspace_id');
            })
            ->where('warehouses.tenant_id', $tenantId)
            ->where('warehouses.workspace_id', $workspaceId)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('warehouses.branch_id', $allowedBranchIds),
            )
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('warehouses.branch_id', (int) $filters['branch_id']),
            )
            ->when(
                filled($filters['status'] ?? null),
                fn ($builder) => $builder->where('warehouses.status', $filters['status']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('warehouses.code', 'like', $search)
                        ->orWhere('warehouses.name', 'like', $search)
                        ->orWhere('branches.code', 'like', $search)
                        ->orWhere('branches.name', 'like', $search);
                });
            })
            ->orderBy('warehouses.id')
            ->select([
                'warehouses.code',
                'warehouses.name',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'warehouses.status',
                'warehouses.created_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'branch_code' => $row->branch_code,
                'branch_name' => $row->branch_name,
                'status' => (string) $row->status,
                'created_at' => (string) $row->created_at,
            ];
        }
    }
}
