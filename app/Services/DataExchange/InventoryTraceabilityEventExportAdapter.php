<?php

namespace App\Services\DataExchange;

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
            'occurred_at' => 'زمان گردش',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        $counterparts = DB::table('operations_inventory_movements as counterpart')
            ->select([
                'counterpart.tenant_id',
                'counterpart.workspace_id',
                'counterpart.product_id',
                'counterpart.reference_type',
                'counterpart.reference_id',
            ])
            ->selectRaw('MAX(CASE WHEN counterpart.quantity > 0 THEN counterpart.warehouse_id END) AS inbound_warehouse_id')
            ->selectRaw('MAX(CASE WHEN counterpart.quantity < 0 THEN counterpart.warehouse_id END) AS outbound_warehouse_id')
            ->whereNotNull('counterpart.reference_type')
            ->whereNotNull('counterpart.reference_id')
            ->groupBy(
                'counterpart.tenant_id',
                'counterpart.workspace_id',
                'counterpart.product_id',
                'counterpart.reference_type',
                'counterpart.reference_id',
            );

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
            ->leftJoinSub(
                $counterparts,
                'transfer_counterparts',
                function ($join): void {
                    $join->on('transfer_counterparts.tenant_id', '=', 'movements.tenant_id')
                        ->on('transfer_counterparts.workspace_id', '=', 'movements.workspace_id')
                        ->on('transfer_counterparts.product_id', '=', 'movements.product_id')
                        ->on('transfer_counterparts.reference_type', '=', 'movements.reference_type')
                        ->on('transfer_counterparts.reference_id', '=', 'movements.reference_id');
                },
            )
            ->leftJoin('operations_warehouses as current_warehouses', function ($join): void {
                $join->on('current_warehouses.id', '=', 'movements.warehouse_id')
                    ->on('current_warehouses.tenant_id', '=', 'movements.tenant_id')
                    ->on('current_warehouses.workspace_id', '=', 'movements.workspace_id');
            })
            ->leftJoin('branches as current_branches', function ($join): void {
                $join->on('current_branches.id', '=', 'current_warehouses.branch_id')
                    ->on('current_branches.tenant_id', '=', 'current_warehouses.tenant_id')
                    ->on('current_branches.workspace_id', '=', 'current_warehouses.workspace_id');
            })
            ->leftJoin('operations_warehouses as from_warehouses', function ($join): void {
                $join->on('from_warehouses.id', '=', DB::raw("CASE WHEN movements.quantity < 0 THEN movements.warehouse_id ELSE transfer_counterparts.outbound_warehouse_id END"))
                    ->on('from_warehouses.tenant_id', '=', 'movements.tenant_id')
                    ->on('from_warehouses.workspace_id', '=', 'movements.workspace_id');
            })
            ->leftJoin('operations_warehouses as to_warehouses', function ($join): void {
                $join->on('to_warehouses.id', '=', DB::raw("CASE WHEN movements.quantity > 0 THEN movements.warehouse_id ELSE transfer_counterparts.inbound_warehouse_id END"))
                    ->on('to_warehouses.tenant_id', '=', 'movements.tenant_id')
                    ->on('to_warehouses.workspace_id', '=', 'movements.workspace_id');
            })
            ->leftJoin('branches as from_branches', function ($join): void {
                $join->on('from_branches.id', '=', 'from_warehouses.branch_id')
                    ->on('from_branches.tenant_id', '=', 'from_warehouses.tenant_id')
                    ->on('from_branches.workspace_id', '=', 'from_warehouses.workspace_id');
            })
            ->leftJoin('branches as to_branches', function ($join): void {
                $join->on('to_branches.id', '=', 'to_warehouses.branch_id')
                    ->on('to_branches.tenant_id', '=', 'to_warehouses.tenant_id')
                    ->on('to_branches.workspace_id', '=', 'to_warehouses.workspace_id');
            })
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
            ->when($allowedBranchIds !== null, function ($builder) use ($allowedBranchIds): void {
                // A cross-branch transfer is visible only when both endpoints are
                // inside the viewer's authorized branch set.
                $builder->whereIn('current_warehouses.branch_id', $allowedBranchIds);
                $builder->where(function ($scope) use ($allowedBranchIds): void {
                    $scope->whereNull('transfer_counterparts.inbound_warehouse_id')
                        ->orWhereIn('transfer_counterparts.inbound_warehouse_id', function ($query) use ($allowedBranchIds): void {
                            $query->select('id')->from('operations_warehouses')->whereIn('branch_id', $allowedBranchIds);
                        });
                });
                $builder->where(function ($scope) use ($allowedBranchIds): void {
                    $scope->whereNull('transfer_counterparts.outbound_warehouse_id')
                        ->orWhereIn('transfer_counterparts.outbound_warehouse_id', function ($query) use ($allowedBranchIds): void {
                            $query->select('id')->from('operations_warehouses')->whereIn('branch_id', $allowedBranchIds);
                        });
                });
            })
            ->when(filled($filters['branch_id'] ?? null), function ($builder) use ($filters): void {
                $branchId = (int) $filters['branch_id'];
                $builder->where(function ($scope) use ($branchId): void {
                    $scope->where('from_warehouses.branch_id', $branchId)
                        ->orWhere('to_warehouses.branch_id', $branchId)
                        ->orWhere('current_warehouses.branch_id', $branchId);
                });
            })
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
                'from_warehouses.name as from_warehouse_name',
                'from_branches.name as from_branch_name',
                'to_warehouses.name as to_warehouse_name',
                'to_branches.name as to_branch_name',
                'movements.reference_type as source_type',
                'movements.created_at as occurred_at',
                'allocations.quantity as allocation_quantity',
            ]);

        foreach ($query->cursor() as $row) {
            $kind = (string) $row->kind;
            yield [
                'product_sku' => $row->product_sku,
                'product_name' => $row->product_name,
                'tracking_mode' => $kind === 'serial' ? 'سریالی' : 'بچ‌محور',
                'lot_number' => $kind === 'lot' ? ($row->lot_code ?? $row->identifier) : null,
                'serial_number' => $kind === 'serial' ? $row->identifier : null,
                'event_type' => (string) $row->event_type,
                'quantity' => (string) ((string) $row->movement_quantity)[0] === '-'
                    ? '-'.(string) $row->allocation_quantity
                    : (string) $row->allocation_quantity,
                'from_warehouse_name' => $row->from_warehouse_name,
                'from_branch_name' => $row->from_branch_name,
                'to_warehouse_name' => $row->to_warehouse_name,
                'to_branch_name' => $row->to_branch_name,
                'source_type' => $row->source_type,
                'occurred_at' => $row->occurred_at,
            ];
        }
    }
}
