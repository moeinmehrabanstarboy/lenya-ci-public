<?php

namespace App\Services\DataExchange;

use App\Support\Operations\Decimal;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class InventoryTraceabilityExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'inventory_traceability';
    }

    public function label(): string
    {
        return 'رهگیری بچ و شماره‌سریال انبار';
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
            'expires_on' => 'تاریخ انقضا',
            'warehouse_name' => 'انبار',
            'branch_name' => 'شعبه',
            'received_quantity' => 'مقدار اولیه',
            'remaining_quantity' => 'مانده فیزیکی',
            'reserved_quantity' => 'رزروشده',
            'available_quantity' => 'موجودی آزاد',
            'received_at' => 'زمان دریافت',
            'source_type' => 'نوع سند مبدا',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        $reservedByUnit = DB::table('operations_stock_reservation_traceability_allocations as allocations')
            ->join('operations_stock_reservations as reservations', function ($join): void {
                $join->on('reservations.id', '=', 'allocations.reservation_id')
                    ->on('reservations.tenant_id', '=', 'allocations.tenant_id')
                    ->on('reservations.workspace_id', '=', 'allocations.workspace_id')
                    ->on('reservations.product_id', '=', 'allocations.product_id');
            })
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
            ->where('reservations.status', 'reserved')
            ->select([
                'allocations.tenant_id',
                'allocations.workspace_id',
                'allocations.product_id',
                'allocations.traceability_unit_id',
                'reservations.warehouse_id',
            ])
            ->selectRaw('SUM(allocations.quantity) AS reserved_quantity')
            ->groupBy(
                'allocations.tenant_id',
                'allocations.workspace_id',
                'allocations.product_id',
                'allocations.traceability_unit_id',
                'reservations.warehouse_id',
            );

        $movementBalances = DB::table('operations_inventory_movement_traceability as allocations')
            ->join('operations_inventory_movements as movements', function ($join): void {
                $join->on('movements.id', '=', 'allocations.movement_id')
                    ->on('movements.tenant_id', '=', 'allocations.tenant_id')
                    ->on('movements.workspace_id', '=', 'allocations.workspace_id')
                    ->on('movements.product_id', '=', 'allocations.product_id');
            })
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
            ->select([
                'allocations.tenant_id',
                'allocations.workspace_id',
                'allocations.product_id',
                'allocations.traceability_unit_id',
                'movements.warehouse_id',
            ])
            ->selectRaw('SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) AS remaining_quantity')
            ->selectRaw('SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE 0 END) AS received_quantity')
            ->selectRaw('MIN(CASE WHEN movements.quantity > 0 THEN movements.created_at END) AS received_at')
            ->selectRaw("MAX(CASE WHEN movements.quantity > 0 THEN COALESCE(movements.reference_type, movements.type) END) AS source_type")
            ->groupBy(
                'allocations.tenant_id',
                'allocations.workspace_id',
                'allocations.product_id',
                'allocations.traceability_unit_id',
                'movements.warehouse_id',
            )
            ->havingRaw('SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) > 0');

        $query = DB::table('operations_inventory_traceability_units as units')
            ->joinSub($movementBalances, 'balances', function ($join): void {
                $join->on('balances.tenant_id', '=', 'units.tenant_id')
                    ->on('balances.workspace_id', '=', 'units.workspace_id')
                    ->on('balances.product_id', '=', 'units.product_id')
                    ->on('balances.traceability_unit_id', '=', 'units.id');
            })
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'units.product_id')
                    ->on('products.tenant_id', '=', 'units.tenant_id')
                    ->on('products.workspace_id', '=', 'units.workspace_id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'balances.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'units.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'units.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'warehouses.branch_id')
                    ->on('branches.tenant_id', '=', 'warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'warehouses.workspace_id');
            })
            ->leftJoinSub(
                $reservedByUnit,
                'active_trace_reservations',
                function ($join): void {
                    $join->on('active_trace_reservations.tenant_id', '=', 'units.tenant_id')
                        ->on('active_trace_reservations.workspace_id', '=', 'units.workspace_id')
                        ->on('active_trace_reservations.product_id', '=', 'units.product_id')
                        ->on('active_trace_reservations.traceability_unit_id', '=', 'units.id')
                        ->on('active_trace_reservations.warehouse_id', '=', 'balances.warehouse_id');
                },
            )
            ->where('units.tenant_id', $tenantId)
            ->where('units.workspace_id', $workspaceId)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('warehouses.branch_id', $allowedBranchIds),
            )
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('warehouses.branch_id', (int) $filters['branch_id']),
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
            ->orderBy('units.id')
            ->orderBy('warehouses.id')
            ->select([
                'products.sku as product_sku',
                'products.name as product_name',
                'units.kind',
                'units.identifier',
                'units.lot_code',
                'units.expiry_ai',
                'warehouses.name as warehouse_name',
                'branches.name as branch_name',
                'balances.received_quantity',
                'balances.remaining_quantity',
                'balances.received_at',
                'balances.source_type',
            ])
            ->selectRaw("COALESCE(active_trace_reservations.reserved_quantity, '0.0000') AS reserved_quantity");

        foreach ($query->cursor() as $row) {
            $reserved = Decimal::add((string) $row->reserved_quantity, '0.0000');
            $remaining = Decimal::add((string) $row->remaining_quantity, '0.0000');
            if (Decimal::compare($reserved, $remaining) > 0) {
                throw new RuntimeException('Active traceability reservations exceed physical stock for an inventory unit.');
            }

            $kind = (string) $row->kind;
            $yield = [
                'product_sku' => $row->product_sku,
                'product_name' => $row->product_name,
                'tracking_mode' => $kind === 'serial' ? 'سریالی' : 'بچ‌محور',
                'lot_number' => $kind === 'lot' ? ($row->lot_code ?? $row->identifier) : null,
                'serial_number' => $kind === 'serial' ? $row->identifier : null,
                'expires_on' => $row->expiry_ai,
                'warehouse_name' => $row->warehouse_name,
                'branch_name' => $row->branch_name,
                'received_quantity' => (string) $row->received_quantity,
                'remaining_quantity' => $remaining,
                'reserved_quantity' => $reserved,
                'available_quantity' => Decimal::subtract($remaining, $reserved),
                'received_at' => $row->received_at,
                'source_type' => $row->source_type,
            ];

            yield $yield;
        }
    }
}
