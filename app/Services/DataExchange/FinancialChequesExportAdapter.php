<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class FinancialChequesExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'financial_cheques';
    }

    public function label(): string
    {
        return 'دفتر چک‌های دریافتی و صادره';
    }

    public function permission(): string
    {
        return 'cheques.view';
    }

    public function columns(): array
    {
        return [
            'direction' => 'جهت چک',
            'cheque_number' => 'شماره چک',
            'bank_name' => 'بانک',
            'party_name' => 'طرف چک',
            'account_name' => 'حساب بانکی',
            'branch_code' => 'کد شعبه',
            'branch_name' => 'نام شعبه',
            'amount' => 'مبلغ',
            'currency' => 'ارز',
            'exchange_rate' => 'نرخ تبدیل ثبت‌شده',
            'issue_date' => 'تاریخ صدور',
            'due_date' => 'تاریخ سررسید',
            'status' => 'وضعیت',
            'reference' => 'مرجع',
            'created_at' => 'تاریخ ثبت',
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

        $query = DB::table('financial_cheques as cheques')
            ->join('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'cheques.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'cheques.tenant_id')
                    ->on('accounts.workspace_id', '=', 'cheques.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'cheques.branch_id')
                    ->on('branches.tenant_id', '=', 'cheques.tenant_id')
                    ->on('branches.workspace_id', '=', 'cheques.workspace_id');
            })
            ->where('cheques.tenant_id', $tenantId)
            ->where('cheques.workspace_id', $workspaceId)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('cheques.branch_id', $allowedBranchIds),
            )
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('cheques.branch_id', (int) $filters['branch_id']),
            )
            ->when(
                filled($filters['direction'] ?? null)
                    && in_array($filters['direction'], ['incoming', 'outgoing'], true),
                fn ($builder) => $builder->where('cheques.direction', $filters['direction']),
            )
            ->when(
                filled($filters['currency'] ?? null),
                fn ($builder) => $builder->where('cheques.currency', strtoupper(trim((string) $filters['currency']))),
            )
            ->when(
                filled($filters['status'] ?? null),
                fn ($builder) => $builder->where('cheques.status', (string) $filters['status']),
            )
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('cheques.due_date', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('cheques.due_date', '<=', $filters['to']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('cheques.cheque_number', 'like', $search)
                        ->orWhere('cheques.bank_name', 'like', $search)
                        ->orWhere('cheques.party_name', 'like', $search)
                        ->orWhere('cheques.reference', 'like', $search)
                        ->orWhere('branches.name', 'like', $search)
                        ->orWhere('branches.code', 'like', $search)
                        ->orWhere('accounts.name', 'like', $search);
                });
            })
            // Payroll-linked instruments are excluded from this general-purpose
            // export, including cheques whose salary payable is linked only by
            // a settlement allocation rather than the legacy primary payable.
            ->whereNotExists(function ($subQuery): void {
                $subQuery->selectRaw('1')
                    ->from('financial_payables as payroll_primary')
                    ->whereColumn('payroll_primary.tenant_id', 'cheques.tenant_id')
                    ->whereColumn('payroll_primary.workspace_id', 'cheques.workspace_id')
                    ->whereColumn('payroll_primary.id', 'cheques.payable_id')
                    ->whereNotNull('payroll_primary.payroll_slip_id');
            })
            ->whereNotExists(function ($subQuery): void {
                $subQuery->selectRaw('1')
                    ->from('financial_cheque_settlement_allocations as allocations')
                    ->join('financial_payables as payroll_allocations', function ($join): void {
                        $join->on('payroll_allocations.id', '=', 'allocations.payable_id')
                            ->on('payroll_allocations.tenant_id', '=', 'allocations.tenant_id')
                            ->on('payroll_allocations.workspace_id', '=', 'allocations.workspace_id');
                    })
                    ->whereColumn('allocations.tenant_id', 'cheques.tenant_id')
                    ->whereColumn('allocations.workspace_id', 'cheques.workspace_id')
                    ->whereColumn('allocations.cheque_id', 'cheques.id')
                    ->where('allocations.document_type', 'payable')
                    ->whereNotNull('payroll_allocations.payroll_slip_id');
            })
            ->orderBy('cheques.due_date')
            ->orderBy('cheques.id')
            ->select([
                'cheques.direction',
                'cheques.cheque_number',
                'cheques.bank_name',
                'cheques.party_name',
                'accounts.name as account_name',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'cheques.amount',
                'cheques.currency',
                'cheques.exchange_rate',
                'cheques.issue_date',
                'cheques.due_date',
                'cheques.status',
                'cheques.reference',
                'cheques.created_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'direction' => (string) $row->direction,
                'cheque_number' => (string) $row->cheque_number,
                'bank_name' => (string) $row->bank_name,
                'party_name' => (string) $row->party_name,
                'account_name' => (string) $row->account_name,
                'branch_code' => $row->branch_code,
                'branch_name' => $row->branch_name,
                'amount' => (string) $row->amount,
                'currency' => strtoupper((string) $row->currency),
                'exchange_rate' => $row->exchange_rate === null ? null : (string) $row->exchange_rate,
                'issue_date' => $row->issue_date === null ? null : (string) $row->issue_date,
                'due_date' => (string) $row->due_date,
                'status' => (string) $row->status,
                'reference' => $row->reference,
                'created_at' => (string) $row->created_at,
            ];
        }
    }
}
