<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class InventoryExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'inventory';
    }

    public function label(): string
    {
        return 'موجودی انبار';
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
            'warehouse_code' => 'کد انبار',
            'warehouse_name' => 'انبار',
            'branch_name' => 'شعبه',
            'quantity' => 'موجودی',
            'reserved_quantity' => 'رزروشده',
            'available_quantity' => 'موجودی آزاد',
        ];
    }

    public function rows(int $tenantId, int $workspaceId, array $filters, ?array $allowedBranchIds): iterable
    {
        $query = DB::table('operations_stock_balances as balances')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'balances.product_id')
                    ->on('products.tenant_id', '=', 'balances.tenant_id')
                    ->on('products.workspace_id', '=', 'balances.workspace_id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'balances.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'balances.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'balances.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'warehouses.branch_id')
                    ->on('branches.tenant_id', '=', 'warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'warehouses.workspace_id');
            })
            ->where('balances.tenant_id', $tenantId)
            ->where('balances.workspace_id', $workspaceId)
            ->when($allowedBranchIds !== null, fn ($q) => $q->whereIn('warehouses.branch_id', $allowedBranchIds))
            ->when(filled($filters['branch_id'] ?? null), fn ($q) => $q->where('warehouses.branch_id', (int) $filters['branch_id']))
            ->when(filled($filters['search'] ?? null), fn ($q) => $q->where(function ($nested) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $nested->where('products.name', 'like', $search)
                    ->orWhere('products.sku', 'like', $search);
            }))
            ->orderBy('balances.id')
            ->select([
                'products.sku as product_sku',
                'products.name as product_name',
                'warehouses.code as warehouse_code',
                'warehouses.name as warehouse_name',
                'branches.name as branch_name',
                'balances.quantity',
                'balances.reserved_quantity',
            ])
            ->selectRaw('(balances.quantity - balances.reserved_quantity) as available_quantity');

        foreach ($query->cursor() as $row) {
            yield [
                'product_sku' => $row->product_sku,
                'product_name' => $row->product_name,
                'warehouse_code' => $row->warehouse_code,
                'warehouse_name' => $row->warehouse_name,
                'branch_name' => $row->branch_name,
                'quantity' => (string) $row->quantity,
                'reserved_quantity' => (string) $row->reserved_quantity,
                'available_quantity' => (string) $row->available_quantity,
            ];
        }
    }
}
