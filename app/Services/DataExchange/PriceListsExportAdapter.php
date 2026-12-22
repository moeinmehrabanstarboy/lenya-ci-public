<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class PriceListsExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'price_lists';
    }

    public function label(): string
    {
        return 'فهرست‌های قیمت و اقلام';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'source_reference' => 'شناسه فهرست مبدأ',
            'code' => 'کد داخلی فهرست',
            'name' => 'نام فهرست قیمت',
            'currency' => 'ارز',
            'branch_code' => 'کد شعبه',
            'branch_name' => 'نام شعبه',
            'valid_from' => 'شروع اعتبار',
            'valid_until' => 'پایان اعتبار',
            'status' => 'وضعیت',
            'product_sku' => 'SKU',
            'product_name' => 'نام کالا یا خدمت',
            'unit_price' => 'قیمت واحد',
            'updated_at' => 'آخرین تغییر',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        $query = DB::table('operations_price_list_items as items')
            ->join('operations_price_lists as lists', function ($join): void {
                $join->on('lists.id', '=', 'items.price_list_id')
                    ->on('lists.tenant_id', '=', 'items.tenant_id')
                    ->on('lists.workspace_id', '=', 'items.workspace_id');
            })
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'items.product_id')
                    ->on('products.tenant_id', '=', 'items.tenant_id')
                    ->on('products.workspace_id', '=', 'items.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'lists.branch_id')
                    ->on('branches.tenant_id', '=', 'lists.tenant_id')
                    ->on('branches.workspace_id', '=', 'lists.workspace_id');
            })
            ->where('items.tenant_id', $tenantId)
            ->where('items.workspace_id', $workspaceId)
            ->when($allowedBranchIds !== null, fn ($builder) => $builder->where(
                fn ($scope) => $scope->whereNull('lists.branch_id')
                    ->orWhereIn('lists.branch_id', $allowedBranchIds),
            ))
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('lists.branch_id', (int) $filters['branch_id']),
            )
            ->when(
                filled($filters['status'] ?? null),
                fn ($builder) => $builder->where('lists.status', $filters['status']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('lists.source_reference', 'like', $search)
                        ->orWhere('lists.code', 'like', $search)
                        ->orWhere('lists.name', 'like', $search)
                        ->orWhere('products.sku', 'like', $search)
                        ->orWhere('products.name', 'like', $search)
                        ->orWhere('branches.code', 'like', $search)
                        ->orWhere('branches.name', 'like', $search);
                });
            })
            ->when(filled($filters['from'] ?? null), fn ($builder) => $builder->whereDate('lists.created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($builder) => $builder->whereDate('lists.created_at', '<=', $filters['to']))
            ->orderBy('lists.id')
            ->orderBy('items.id')
            ->select([
                'lists.source_reference',
                'lists.code',
                'lists.name',
                'lists.currency',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'lists.valid_from',
                'lists.valid_until',
                'lists.status',
                'products.sku as product_sku',
                'products.name as product_name',
                'items.unit_price',
                'items.updated_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'source_reference' => $row->source_reference,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'currency' => strtoupper((string) $row->currency),
                'branch_code' => $row->branch_code,
                'branch_name' => $row->branch_name,
                'valid_from' => $row->valid_from,
                'valid_until' => $row->valid_until,
                'status' => (string) $row->status,
                'product_sku' => (string) $row->product_sku,
                'product_name' => (string) $row->product_name,
                'unit_price' => (string) $row->unit_price,
                'updated_at' => (string) $row->updated_at,
            ];
        }
    }
}
