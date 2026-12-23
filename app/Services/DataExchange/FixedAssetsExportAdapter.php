<?php

namespace App\Services\DataExchange;

use Carbon\\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class FixedAssetsExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'fixed_assets';
    }

    public function label(): string
    {
        return 'دارایی‌های ثابت و تجهیزات';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'asset_code' => 'شناسه دارایی',
            'name' => 'نام دارایی',
            'category' => 'دسته دارایی',
            'manufacturer' => 'سازنده',
            'model' => 'مدل',
            'serial_number' => 'شماره سریال',
            'acquired_on' => 'تاریخ تحصیل',
            'acquisition_cost' => 'بهای تحصیل',
            'currency' => 'ارز',
            'source_reference' => 'مرجع مبدأ',
            'branch_code' => 'کد شعبه',
            'branch_name' => 'نام شعبه',
            'custodian_name' => 'مسئول نگهداری',
            'location' => 'محل استقرار',
            'status' => 'وضعیت دارایی',
            'disposed_at' => 'تاریخ اسقاط',
            'has_disposal_reason' => 'دارای توضیح اسقاط',
            'revision' => 'نسخه رکورد',
            'updated_at' => 'آخرین تغییر',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        if ($allowedBranchIds !== null && $allowedBranchIds === []) {
            return [];
        }

        $query = DB::table('fixed_assets as assets')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'assets.branch_id')
                    ->on('branches.tenant_id', '=', 'assets.tenant_id')
                    ->on('branches.workspace_id', '=', 'assets.workspace_id');
            })
            ->leftJoin('users as custodians', 'custodians.id', '=', 'assets.custodian_user_id')
            ->where('assets.tenant_id', $tenantId)
            ->where('assets.workspace_id', $workspaceId)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('assets.branch_id', $allowedBranchIds),
            )
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('assets.branch_id', (int) $filters['branch_id']),
            )
            ->when(
                filled($filters['currency'] ?? null),
                fn ($builder) => $builder->where('assets.currency', strtoupper(trim((string) $filters['currency']))),
            )
            ->when(
                filled($filters['status'] ?? null),
                fn ($builder) => $builder->where('assets.status', (string) $filters['status']),
            )
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('assets.acquired_on', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('assets.acquired_on', '<=', $filters['to']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('assets.asset_code', 'like', $search)
                        ->orWhere('assets.name', 'like', $search)
                        ->orWhere('assets.category', 'like', $search)
                        ->orWhere('assets.serial_number', 'like', $search)
                        ->orWhere('assets.source_reference', 'like', $search)
                        ->orWhere('branches.name', 'like', $search)
                        ->orWhere('branches.code', 'like', $search);
                });
            })
            ->orderBy('assets.asset_code')
            ->orderBy('assets.id')
            ->select([
                'assets.asset_code',
                'assets.name',
                'assets.category',
                'assets.manufacturer',
                'assets.model',
                'assets.serial_number',
                'assets.acquired_on',
                'assets.acquisition_cost',
                'assets.currency',
                'assets.source_reference',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'custodians.name as custodian_name',
                'assets.location',
                'assets.status',
                'assets.disposed_at',
                'assets.disposed_reason',
                'assets.revision',
                'assets.updated_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'asset_code' => (string) $row->asset_code,
                'name' => (string) $row->name,
                'category' => (string) $row->category,
                'manufacturer' => $row->manufacturer,
                'model' => $row->model,
                'serial_number' => $row->serial_number,
                'acquired_on' => (string) $row->acquired_on,
                'acquisition_cost' => (string) $row->acquisition_cost,
                'currency' => strtoupper((string) $row->currency),
                'source_reference' => $row->source_reference,
                'branch_code' => $row->branch_code,
                'branch_name' => $row->branch_name,
                'custodian_name' => $row->custodian_name,
                'location' => $row->location,
                'status' => (string) $row->status,
                'disposed_at' => $row->disposed_at === null
                    ? null
                    : CarbonImmutable::parse($row->disposed_at)->toDateString(),
                'has_disposal_reason' => filled($row->disposed_reason) ? 1 : 0,
                'revision' => (int) $row->revision,
                'updated_at' => (string) $row->updated_at,
            ];
        }
    }
}
