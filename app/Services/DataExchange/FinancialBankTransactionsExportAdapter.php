<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class FinancialBankTransactionsExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'financial_bank_transactions';
    }

    public function label(): string
    {
        return 'گردش صورت‌حساب حساب‌های بانکی';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'transaction_date' => 'تاریخ تراکنش',
            'account_name' => 'حساب بانکی',
            'branch_code' => 'کد شعبه',
            'branch_name' => 'نام شعبه',
            'amount' => 'مبلغ با علامت گردش',
            'currency' => 'ارز',
            'description' => 'شرح صورت‌حساب',
            'external_reference' => 'مرجع خارجی',
            'status' => 'وضعیت تطبیق',
            'match_type' => 'نوع تطبیق',
            'allocation_count' => 'تعداد تخصیص دفترکل',
            'created_at' => 'زمان ورود',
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

        $allocationCount = DB::table('financial_bank_transaction_allocations as allocations')
            ->selectRaw('COUNT(*)')
            ->whereColumn('allocations.tenant_id', 'transactions.tenant_id')
            ->whereColumn('allocations.workspace_id', 'transactions.workspace_id')
            ->whereColumn('allocations.bank_transaction_id', 'transactions.id');

        $query = DB::table('financial_bank_transactions as transactions')
            ->join('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'transactions.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'transactions.tenant_id')
                    ->on('accounts.workspace_id', '=', 'transactions.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'accounts.branch_id')
                    ->on('branches.tenant_id', '=', 'accounts.tenant_id')
                    ->on('branches.workspace_id', '=', 'accounts.workspace_id');
            })
            ->leftJoin('financial_bank_cheque_reconciliations as cheque_matches', function ($join): void {
                $join->on('cheque_matches.bank_transaction_id', '=', 'transactions.id')
                    ->on('cheque_matches.tenant_id', '=', 'transactions.tenant_id')
                    ->on('cheque_matches.workspace_id', '=', 'transactions.workspace_id');
            })
            ->where('transactions.tenant_id', $tenantId)
            ->where('transactions.workspace_id', $workspaceId)
            ->where('accounts.type', 'bank')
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
                fn ($builder) => $builder->where('transactions.currency', strtoupper(trim((string) $filters['currency']))),
            )
            ->when(
                filled($filters['status'] ?? null),
                fn ($builder) => $builder->where('transactions.status', (string) $filters['status']),
            )
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('transactions.transaction_date', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('transactions.transaction_date', '<=', $filters['to']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('transactions.description', 'like', $search)
                        ->orWhere('transactions.external_reference', 'like', $search)
                        ->orWhere('accounts.name', 'like', $search)
                        ->orWhere('branches.name', 'like', $search)
                        ->orWhere('branches.code', 'like', $search);
                });
            })
            ->orderBy('transactions.transaction_date')
            ->orderBy('transactions.id')
            ->select([
                'transactions.transaction_date',
                'accounts.name as account_name',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'transactions.amount',
                'transactions.currency',
                'transactions.description',
                'transactions.external_reference',
                'transactions.status',
                'transactions.created_at',
                'cheque_matches.id as cheque_reconciliation_id',
            ])
            ->selectSub($allocationCount, 'allocation_count');

        foreach ($query->cursor() as $row) {
            $allocationsForRow = (int) $row->allocation_count;
            $matchType = $row->cheque_reconciliation_id !== null
                ? 'cheque'
                : ($allocationsForRow > 0
                    ? 'allocation'
                    : ($row->status === 'matched'
                        ? 'ledger'
                        : ($row->status === 'ignored' ? 'ignored' : 'unmatched')));

            yield [
                'transaction_date' => (string) $row->transaction_date,
                'account_name' => (string) $row->account_name,
                'branch_code' => $row->branch_code,
                'branch_name' => $row->branch_name,
                'amount' => (string) $row->amount,
                'currency' => strtoupper((string) $row->currency),
                'description' => $row->description,
                'external_reference' => $row->external_reference,
                'status' => (string) $row->status,
                'match_type' => $matchType,
                'allocation_count' => $allocationsForRow,
                'created_at' => (string) $row->created_at,
            ];
        }
    }
}
