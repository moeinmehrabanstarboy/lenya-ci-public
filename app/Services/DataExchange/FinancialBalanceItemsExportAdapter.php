<?php

namespace App\Services\DataExchange;

use App\Support\Operations\Decimal;
use Illuminate\Support\Facades\DB;

final class FinancialBalanceItemsExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'financial_balance_items';
    }

    public function label(): string
    {
        return 'مانده‌های افتتاحیه دارایی و بدهی';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'kind' => 'نوع مانده',
            'name' => 'شرح مانده افتتاحیه',
            'reference' => 'مرجع مبدأ',
            'account_code' => 'کد حساب اصلی',
            'account_name' => 'حساب اصلی',
            'counter_account_code' => 'کد حساب طرف مقابل',
            'counter_account_name' => 'حساب طرف مقابل',
            'amount' => 'مبلغ ثبت اولیه',
            'currency' => 'ارز دفترکل',
            'effective_date' => 'تاریخ اثر',
            'branch_code' => 'کد شعبه',
            'branch_name' => 'نام شعبه',
            'status' => 'وضعیت',
            'created_at' => 'زمان ثبت',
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

        $query = DB::table('financial_balance_items as items')
            ->join('financial_chart_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'items.account_id')
                    ->on('accounts.tenant_id', '=', 'items.tenant_id')
                    ->on('accounts.workspace_id', '=', 'items.workspace_id');
            })
            ->join('financial_chart_accounts as counter_accounts', function ($join): void {
                $join->on('counter_accounts.id', '=', 'items.counter_chart_account_id')
                    ->on('counter_accounts.tenant_id', '=', 'items.tenant_id')
                    ->on('counter_accounts.workspace_id', '=', 'items.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'items.branch_id')
                    ->on('branches.tenant_id', '=', 'items.tenant_id')
                    ->on('branches.workspace_id', '=', 'items.workspace_id');
            })
            ->where('items.tenant_id', $tenantId)
            ->where('items.workspace_id', $workspaceId)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('items.branch_id', $allowedBranchIds),
            )
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('items.branch_id', (int) $filters['branch_id']),
            )
            ->when(
                filled($filters['kind'] ?? null),
                fn ($builder) => $builder->where('items.kind', (string) $filters['kind']),
            )
            ->when(
                filled($filters['currency'] ?? null),
                fn ($builder) => $builder->where('items.currency', strtoupper(trim((string) $filters['currency']))),
            )
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('items.effective_date', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('items.effective_date', '<=', $filters['to']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('items.name', 'like', $search)
                        ->orWhere('items.reference', 'like', $search)
                        ->orWhere('accounts.code', 'like', $search)
                        ->orWhere('accounts.name', 'like', $search)
                        ->orWhere('counter_accounts.code', 'like', $search)
                        ->orWhere('counter_accounts.name', 'like', $search)
                        ->orWhere('branches.code', 'like', $search)
                        ->orWhere('branches.name', 'like', $search);
                });
            })
            ->orderBy('items.effective_date')
            ->orderBy('items.reference')
            ->select([
                'items.kind',
                'items.name',
                'items.reference',
                'accounts.code as account_code',
                'accounts.name as account_name',
                'counter_accounts.code as counter_account_code',
                'counter_accounts.name as counter_account_name',
                'items.amount',
                'items.currency',
                'items.effective_date',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'items.status',
                'items.created_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'kind' => (string) $row->kind,
                'name' => (string) $row->name,
                'reference' => $row->reference,
                'account_code' => (string) $row->account_code,
                'account_name' => (string) $row->account_name,
                'counter_account_code' => (string) $row->counter_account_code,
                'counter_account_name' => (string) $row->counter_account_name,
                'amount' => Decimal::add('0.0000', (string) $row->amount),
                'currency' => strtoupper((string) $row->currency),
                'effective_date' => (string) $row->effective_date,
                'branch_code' => $row->branch_code,
                'branch_name' => $row->branch_name,
                'status' => (string) $row->status,
                'created_at' => (string) $row->created_at,
            ];
        }
    }
}
