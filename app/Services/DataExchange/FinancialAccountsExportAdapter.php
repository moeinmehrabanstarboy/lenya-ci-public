<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class FinancialAccountsExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'financial_accounts';
    }

    public function label(): string
    {
        return 'حساب‌های مالی Workspace';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'name' => 'نام حساب',
            'type' => 'نوع حساب',
            'currency' => 'ارز حساب',
            'branch_code' => 'کد شعبه',
            'branch_name' => 'نام شعبه',
            'is_active' => 'وضعیت فعال',
            'has_shared_identity' => 'دارای هویت مشترک',
            'created_at' => 'تاریخ ایجاد',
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

        $query = DB::table('financial_accounts as accounts')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'accounts.branch_id')
                    ->on('branches.tenant_id', '=', 'accounts.tenant_id')
                    ->on('branches.workspace_id', '=', 'accounts.workspace_id');
            })
            ->where('accounts.tenant_id', $tenantId)
            ->where('accounts.workspace_id', $workspaceId)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('accounts.branch_id', $allowedBranchIds),
            )
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('accounts.branch_id', (int) $filters['branch_id']),
            )
            ->when(
                filled($filters['currency'] ?? null),
                fn ($builder) => $builder->where('accounts.currency', strtoupper(trim((string) $filters['currency']))),
            )
            ->when(
                filled($filters['status'] ?? null),
                fn ($builder) => $builder->where('accounts.is_active', $filters['status'] === 'active'),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('accounts.name', 'like', $search)
                        ->orWhere('accounts.type', 'like', $search)
                        ->orWhere('branches.name', 'like', $search)
                        ->orWhere('branches.code', 'like', $search);
                });
            })
            ->orderBy('accounts.name')
            ->orderBy('accounts.id')
            ->select([
                'accounts.name',
                'accounts.type',
                'accounts.currency',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'accounts.is_active',
                'accounts.shared_account_id',
                'accounts.id as account_id',
                'accounts.created_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'currency' => strtoupper((string) $row->currency),
                'branch_code' => $row->branch_code,
                'branch_name' => $row->branch_name,
                'is_active' => (bool) $row->is_active ? 1 : 0,
                'has_shared_identity' => $row->shared_account_id !== null
                    && (int) $row->shared_account_id !== (int) $row->account_id ? 1 : 0,
                'created_at' => (string) $row->created_at,
            ];
        }
    }
}
