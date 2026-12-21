<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class InventoryMovementExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'inventory_movements';
    }

    public function label(): string
    {
        return 'گردش موجودی انبار';
    }

    public function permission(): string
    {
        return 'operations.view';
    }

    public function columns(): array
    {
        return [
            'product_sku' => 'SKU',
            'product_name' => 'کالا',
            'movement_type' => 'نوع گردش',
            'quantity' => 'تغییر موجودی',
            'warehouse_name' => 'انبار',
            'branch_name' => 'شعبه',
            'reference_type' => 'نوع سند مرتبط',
            'occurred_at' => 'زمان ثبت',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        $query = DB::table('operations_inventory_movements as movements')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'movements.product_id')
                    ->on('products.tenant_id', '=', 'movements.tenant_id')
                    ->on('products.workspace_id', '=', 'movements.workspace_id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'movements.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'movements.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'movements.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'warehouses.branch_id')
                    ->on('branches.tenant_id', '=', 'warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'warehouses.workspace_id');
            })
            ->where('movements.tenant_id', $tenantId)
            ->where('movements.workspace_id', $workspaceId)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('warehouses.branch_id', $allowedBranchIds),
            )
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('warehouses.branch_id', (int) $filters['branch_id']),
            )
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('movements.created_at', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('movements.created_at', '<=', $filters['to']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('products.name', 'like', $search)
                        ->orWhere('products.sku', 'like', $search);
                });
            })
            ->orderBy('movements.id')
            ->select([
                'products.sku as product_sku',
                'products.name as product_name',
                'movements.type as movement_type',
                'movements.quantity',
                'warehouses.name as warehouse_name',
                'branches.name as branch_name',
                'movements.reference_type',
                'movements.created_at as occurred_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'product_sku' => $row->product_sku,
                'product_name' => $row->product_name,
                'movement_type' => $row->movement_type,
                'quantity' => (string) $row->quantity,
                'warehouse_name' => $row->warehouse_name,
                'branch_name' => $row->branch_name,
                'reference_type' => $row->reference_type,
                'occurred_at' => $row->occurred_at,
            ];
        }
    }
}
