<?php

namespace App\Services\DataExchange;

use App\Support\Operations\Decimal;
use Illuminate\Support\Facades\DB;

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
                    ->on('reservations.workspace_id', '=', 'allocations.workspace_id');
            })
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
            ->where('reservations.status', 'reserved')
            ->select('allocations.traceability_unit_id')
            ->selectRaw('SUM(allocations.quantity) AS reserved_quantity')
            ->groupBy('allocations.traceability_unit_id');

        $query = DB::table('operations_inventory_traceability_units as units')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'units.product_id')
                    ->on('products.tenant_id', '=', 'units.tenant_id')
                    ->on('products.workspace_id', '=', 'units.workspace_id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'units.warehouse_id')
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
                'active_trace_reservations.traceability_unit_id',
                '=',
                'units.id',
            )
            ->where('units.tenant_id', $tenantId)
            ->where('units.workspace_id', $workspaceId)
            ->where('units.remaining_quantity', '>', 0)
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
                        ->orWhere('units.lot_number', 'like', $search)
                        ->orWhere('units.serial_number', 'like', $search);
                });
            })
            ->orderBy('units.id')
            ->select([
                'products.sku as product_sku',
                'products.name as product_name',
                'units.tracking_mode',
                'units.lot_number',
                'units.serial_number',
                'units.expires_on',
                'warehouses.name as warehouse_name',
                'branches.name as branch_name',
                'units.received_quantity',
                'units.remaining_quantity',
                'units.received_at',
                'units.source_type',
            ])
            ->selectRaw(
                "COALESCE(active_trace_reservations.reserved_quantity, '0.0000') AS reserved_quantity",
            );

        foreach ($query->cursor() as $row) {
            $reserved = Decimal::add((string) $row->reserved_quantity, '0.0000');

            yield [
                'product_sku' => $row->product_sku,
                'product_name' => $row->product_name,
                'tracking_mode' => (string) $row->tracking_mode === 'serial' ? 'سریالی' : 'بچ‌محور',
                'lot_number' => $row->lot_number,
                'serial_number' => $row->serial_number,
                'expires_on' => $row->expires_on,
                'warehouse_name' => $row->warehouse_name,
                'branch_name' => $row->branch_name,
                'received_quantity' => (string) $row->received_quantity,
                'remaining_quantity' => (string) $row->remaining_quantity,
                'reserved_quantity' => $reserved,
                // Do not silently export negative availability if the ledger and
                // active allocation evidence ever become inconsistent.
                'available_quantity' => Decimal::subtract((string) $row->remaining_quantity, $reserved),
                'received_at' => $row->received_at,
                'source_type' => $row->source_type,
            ];
        }
    }
}
