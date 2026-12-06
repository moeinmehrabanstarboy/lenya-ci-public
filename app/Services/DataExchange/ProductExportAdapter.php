<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class ProductExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'products';
    }

    public function label(): string
    {
        return 'کالاها و خدمات';
    }

    public function permission(): string
    {
        return 'operations.view';
    }

    public function columns(): array
    {
        return [
            'sku' => 'SKU',
            'barcode' => 'بارکد',
            'name' => 'نام',
            'type' => 'نوع',
            'unit' => 'واحد',
            'track_inventory' => 'کنترل موجودی',
            'status' => 'وضعیت',
            'created_at' => 'تاریخ ثبت',
        ];
    }

    public function rows(int $tenantId, int $workspaceId, array $filters, ?array $allowedBranchIds): iterable
    {
        $query = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('status', $filters['status']))
            ->when(filled($filters['search'] ?? null), fn ($q) => $q->where(function ($nested) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $nested->where('name', 'like', $search)
                    ->orWhere('sku', 'like', $search)
                    ->orWhere('barcode', 'like', $search);
            }))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('created_at', '<=', $filters['to']))
            ->orderBy('id');

        foreach ($query->cursor() as $row) {
            yield [
                'sku' => $row->sku,
                'barcode' => $row->barcode,
                'name' => $row->name,
                'type' => $row->type,
                'unit' => $row->unit,
                'track_inventory' => $row->track_inventory ? 'بله' : 'خیر',
                'status' => $row->status,
                'created_at' => $row->created_at,
            ];
        }
    }
}
