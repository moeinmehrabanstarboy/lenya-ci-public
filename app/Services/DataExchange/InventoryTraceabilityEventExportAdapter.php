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
            'event_type' => 'نوع رویداد',
            'quantity' => 'مقدار گردش',
            'from_warehouse_name' => 'انبار مبدا',
            'from_branch_name' => 'شعبه مبدا',
            'to_warehouse_name' => 'انبار مقصد',
            'to_branch_name' => 'شعبه مقصد',
            'source_type' => 'نوع سند مبدا',
            'occurred_at' => 'زمان رویداد',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        $allowedWarehouseIds = $allowedBranchIds === null
            ? null
            : DB::table('operations_warehouses')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->whereIn('branch_id', $allowedBranchIds)
                ->select('id');

        $query = DB::table('operations_inventory_traceability_events as events')
            ->join('operations_inventory_traceability_units as units', function ($join): void {
                $join->on('units.id', '=', 'events.traceability_unit_id')
                    ->on('units.tenant_id', '=', 'events.tenant_id')
                    ->on('units.workspace_id', '=', 'events.workspace_id');
            })
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'units.product_id')
                    ->on('products.tenant_id', '=', 'units.tenant_id')
                    ->on('products.workspace_id', '=', 'units.workspace_id');
            })
            ->leftJoin('operations_warehouses as unit_warehouses', function ($join): void {
                $join->on('unit_warehouses.id', '=', 'units.warehouse_id')
                    ->on('unit_warehouses.tenant_id', '=', 'units.tenant_id')
                    ->on('unit_warehouses.workspace_id', '=', 'units.workspace_id');
            })
            ->leftJoin('operations_warehouses as from_warehouses', function ($join): void {
                $join->on('from_warehouses.id', '=', 'events.from_warehouse_id')
                    ->on('from_warehouses.tenant_id', '=', 'events.tenant_id')
                    ->on('from_warehouses.workspace_id', '=', 'events.workspace_id');
            })
            ->leftJoin('branches as from_branches', function ($join): void {
                $join->on('from_branches.id', '=', 'from_warehouses.branch_id')
                    ->on('from_branches.tenant_id', '=', 'from_warehouses.tenant_id')
                    ->on('from_branches.workspace_id', '=', 'from_warehouses.workspace_id');
            })
            ->leftJoin('operations_warehouses as to_warehouses', function ($join): void {
                $join->on('to_warehouses.id', '=', 'events.to_warehouse_id')
                    ->on('to_warehouses.tenant_id', '=', 'events.tenant_id')
                    ->on('to_warehouses.workspace_id', '=', 'events.workspace_id');
            })
            ->leftJoin('branches as to_branches', function ($join): void {
                $join->on('to_branches.id', '=', 'to_warehouses.branch_id')
                    ->on('to_branches.tenant_id', '=', 'to_warehouses.tenant_id')
                    ->on('to_branches.workspace_id', '=', 'to_warehouses.workspace_id');
            })
            ->where('events.tenant_id', $tenantId)
            ->where('events.workspace_id', $workspaceId)
            ->when($allowedWarehouseIds !== null, function ($builder) use ($allowedWarehouseIds): void {
                // A branch-limited user must be allowed to see every non-null
                // endpoint. Cross-branch transfers are hidden unless both ends
                // are inside the user's allowed warehouse set.
                $builder
                    ->where(function ($scope) use ($allowedWarehouseIds): void {
                        $scope->where(function ($endpoint) use ($allowedWarehouseIds): void {
                            $endpoint->whereNotNull('events.from_warehouse_id')
                                ->whereIn('events.from_warehouse_id', $allowedWarehouseIds);
                        })->orWhere(function ($endpoint) use ($allowedWarehouseIds): void {
                            $endpoint->whereNotNull('events.to_warehouse_id')
                                ->whereIn('events.to_warehouse_id', $allowedWarehouseIds);
                        })->orWhere(function ($endpoint) use ($allowedWarehouseIds): void {
                            $endpoint->whereNull('events.from_warehouse_id')
                                ->whereNull('events.to_warehouse_id')
                                ->whereIn('unit_warehouses.id', $allowedWarehouseIds);
                        });
                    })
                    ->where(function ($endpoint) use ($allowedWarehouseIds): void {
                        $endpoint->whereNull('events.from_warehouse_id')
                            ->orWhereIn('events.from_warehouse_id', $allowedWarehouseIds);
                    })
                    ->where(function ($endpoint) use ($allowedWarehouseIds): void {
                        $endpoint->whereNull('events.to_warehouse_id')
                            ->orWhereIn('events.to_warehouse_id', $allowedWarehouseIds);
                    });
            })
            ->when(filled($filters['branch_id'] ?? null), function ($builder) use ($filters): void {
                $branchId = (int) $filters['branch_id'];
                $builder->where(function ($scope) use ($branchId): void {
                    $scope->where('from_warehouses.branch_id', $branchId)
                        ->orWhere('to_warehouses.branch_id', $branchId)
                        ->orWhere(function ($unitScope) use ($branchId): void {
                            $unitScope->whereNull('events.from_warehouse_id')
                                ->whereNull('events.to_warehouse_id')
                                ->where('unit_warehouses.branch_id', $branchId);
                        });
                });
            })
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('events.occurred_at', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('events.occurred_at', '<=', $filters['to']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('products.name', 'like', $search)
                        ->orWhere('products.sku', 'like', $search)
                        ->orWhere('units.lot_number', 'like', $search)
                        ->orWhere('units.serial_number', 'like', $search);
                });
            })
            ->orderBy('events.id')
            ->select([
                'products.sku as product_sku',
                'products.name as product_name',
                'units.tracking_mode',
                'units.lot_number',
                'units.serial_number',
                'events.event_type',
                'events.quantity',
                'from_warehouses.name as from_warehouse_name',
                'from_branches.name as from_branch_name',
                'to_warehouses.name as to_warehouse_name',
                'to_branches.name as to_branch_name',
                'events.source_type',
                'events.occurred_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'product_sku' => $row->product_sku,
                'product_name' => $row->product_name,
                'tracking_mode' => (string) $row->tracking_mode === 'serial' ? 'سریالی' : 'بچ‌محور',
                'lot_number' => $row->lot_number,
                'serial_number' => $row->serial_number,
                'event_type' => $row->event_type,
                'quantity' => (string) $row->quantity,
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
