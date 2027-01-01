<?php

namespace App\Services\DataExchange;

use App\Support\Operations\Decimal;
use Illuminate\Support\Facades\DB;

final class InventoryTraceabilityEventExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'inventory_traceability_events';
    }

    public function label(): string
    {
        return 'تاریخچه رهگیری بچ و شماره‌سریال';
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
            'tracking_mode' => 'نوع رهگیری',
            'lot_number' => 'شماره بچ / لات',
            'serial_number' => 'شماره‌سریال',
            'event_type' => 'نوع گردش',
            'quantity' => 'مقدار گردش',
            'from_warehouse_name' => 'انبار مبدا',
            'from_branch_name' => 'شعبه مبدا',
            'to_warehouse_name' => 'انبار مقصد',
            'to_branch_name' => 'شعبه مقصد',
            'source_type' => 'نوع سند مبدا',
            'source_id' => 'شناسه سند مبدا',
            'occurred_at' => 'زمان گردش',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        $query = DB::table('operations_inventory_movement_traceability as allocations')
            ->join('operations_inventory_movements as movements', function ($join): void {
                $join->on('movements.id', '=', 'allocations.movement_id')
                    ->on('movements.tenant_id', '=', 'allocations.tenant_id')
                    ->on('movements.workspace_id', '=', 'allocations.workspace_id')
                    ->on('movements.product_id', '=', 'allocations.product_id');
            })
            ->join('operations_inventory_traceability_units as units', function ($join): void {
                $join->on('units.id', '=', 'allocations.traceability_unit_id')
                    ->on('units.tenant_id', '=', 'allocations.tenant_id')
                    ->on('units.workspace_id', '=', 'allocations.workspace_id')
                    ->on('units.product_id', '=', 'allocations.product_id');
            })
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'units.product_id')
                    ->on('products.tenant_id', '=', 'units.tenant_id')
                    ->on('products.workspace_id', '=', 'units.workspace_id');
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
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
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
                        ->orWhere('products.sku', 'like', $search)
                        ->orWhere('units.identifier', 'like', $search)
                        ->orWhere('units.lot_code', 'like', $search);
                });
            })
            ->orderBy('movements.id')
            ->orderBy('allocations.id')
            ->select([
                'products.sku as product_sku',
                'products.name as product_name',
                'units.kind',
                'units.identifier',
                'units.lot_code',
                'movements.type as event_type',
                'movements.quantity as movement_quantity',
                'warehouses.name as warehouse_name',
                'branches.name as branch_name',
                'movements.reference_type as source_type',
                'movements.reference_id as source_id',
                'movements.created_at as occurred_at',
                'allocations.quantity as allocation_quantity',
            ]);

        foreach ($query->cursor() as $row) {
            $kind = (string) $row->kind;
            $movementQuantity = Decimal::compare((string) $row->movement_quantity, '0') < 0
                ? '-'.(string) $row->allocation_quantity
                : (string) $row->allocation_quantity;

            yield [
                'product_sku' => $row->product_sku,
                'product_name' => $row->product_name,
                'tracking_mode' => $kind === 'serial' ? 'سریالی' : 'بچ‌محور',
                'lot_number' => $kind === 'lot' ? ($row->lot_code ?? $row->identifier) : null,
                'serial_number' => $kind === 'serial' ? $row->identifier : null,
                'event_type' => (string) $row->event_type,
                'quantity' => $movementQuantity,
                'from_warehouse_name' => Decimal::compare((string) $row->movement_quantity, '0') < 0 ? $row->warehouse_name : null,
                'from_branch_name' => Decimal::compare((string) $row->movement_quantity, '0') < 0 ? $row->branch_name : null,
                'to_warehouse_name' => Decimal::compare((string) $row->movement_quantity, '0') > 0 ? $row->warehouse_name : null,
                'to_branch_name' => Decimal::compare((string) $row->movement_quantity, '0') > 0 ? $row->branch_name : null,
                'source_type' => $row->source_type,
                'source_id' => $row->source_id === null ? null : (int) $row->source_id,
                'occurred_at' => $row->occurred_at,
            ];
        }
    }
}
