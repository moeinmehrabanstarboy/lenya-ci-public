<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class SalesExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'sales';
    }

    public function label(): string
    {
        return 'خرید و فروش ـ فروش‌ها';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'number' => 'شماره سند',
            'source_reference' => 'شناسه سند در سامانه مبدأ',
            'party_name' => 'مشتری',
            'status' => 'وضعیت',
            'total_amount' => 'مبلغ کل',
            'currency' => 'ارز',
            'created_at' => 'تاریخ ثبت',
            'posted_at' => 'تاریخ قطعی‌شدن',
        ];
    }

    public function rows(int $tenantId, int $workspaceId, array $filters, ?array $allowedBranchIds): iterable
    {
        $query = DB::table('operations_sales_orders as orders')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->leftJoin('operations_parties as parties', function ($join): void {
                $join->on('parties.id', '=', 'orders.party_id')
                    ->on('parties.tenant_id', '=', 'orders.tenant_id')
                    ->on('parties.workspace_id', '=', 'orders.workspace_id');
            })
            ->where('orders.tenant_id', $tenantId)
            ->where('orders.workspace_id', $workspaceId)
            ->when($allowedBranchIds !== null, fn ($q) => $q->whereIn('warehouses.branch_id', $allowedBranchIds))
            ->when(filled($filters['branch_id'] ?? null), fn ($q) => $q->where('warehouses.branch_id', (int) $filters['branch_id']))
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('orders.status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('orders.created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('orders.created_at', '<=', $filters['to']))
            ->orderBy('orders.id')
            ->select([
                'orders.number',
                'orders.source_reference',
                'parties.name as party_name',
                'orders.status',
                'orders.total_amount',
                'orders.currency',
                'orders.created_at',
                'orders.posted_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'number' => $row->number,
                'source_reference' => $row->source_reference,
                'party_name' => $row->party_name,
                'status' => $row->status,
                'total_amount' => (string) $row->total_amount,
                'currency' => $row->currency,
                'created_at' => $row->created_at,
                'posted_at' => $row->posted_at,
            ];
        }
    }
}
