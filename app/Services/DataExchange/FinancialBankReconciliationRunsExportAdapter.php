<?php

namespace App\Services\DataExchange;

use App\Support\Operations\Decimal;
use Illuminate\Support\Facades\DB;

final class FinancialBankReconciliationRunsExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'financial_bank_reconciliation_runs';
    }

    public function label(): string
    {
        return 'گزارش‌های قطعی تطبیق دوره بانکی';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'account_name' => 'حساب بانکی',
            'branch_code' => 'کد شعبه',
            'branch_name' => 'نام شعبه',
            'period_start' => 'شروع دوره',
            'period_end' => 'پایان دوره',
            'currency' => 'ارز',
            'opening_statement_balance' => 'مانده افتتاحیه صورت‌حساب',
            'statement_movement' => 'گردش صورت‌حساب',
            'calculated_statement_balance' => 'مانده محاسبه‌شده صورت‌حساب',
            'closing_statement_balance' => 'مانده نهایی صورت‌حساب',
            'statement_difference' => 'اختلاف محاسبات صورت‌حساب',
            'ledger_balance' => 'مانده دفترکل',
            'ledger_difference' => 'اختلاف با دفترکل',
            'transaction_count' => 'تعداد ردیف‌های بانکی',
            'matched_count' => 'تطبیق‌شده',
            'unmatched_count' => 'تطبیق‌نشده',
            'ignored_count' => 'نادیده‌گرفته‌شده',
            'status' => 'نتیجه بستن دوره',
            'discrepancy_reason' => 'توضیح مغایرت',
            'closed_at' => 'زمان بستن دوره',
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

        $query = DB::table('financial_bank_reconciliation_runs as runs')
            ->join('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'runs.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'runs.tenant_id')
                    ->on('accounts.workspace_id', '=', 'runs.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'runs.branch_id')
                    ->on('branches.tenant_id', '=', 'runs.tenant_id')
                    ->on('branches.workspace_id', '=', 'runs.workspace_id');
            })
            ->where('runs.tenant_id', $tenantId)
            ->where('runs.workspace_id', $workspaceId)
            ->when(
                $allowedBranchIds !== null,
                fn ($builder) => $builder->whereIn('runs.branch_id', $allowedBranchIds),
            )
            ->when(
                filled($filters['branch_id'] ?? null),
                fn ($builder) => $builder->where('runs.branch_id', (int) $filters['branch_id']),
            )
            ->when(
                filled($filters['currency'] ?? null),
                fn ($builder) => $builder->where('runs.currency', strtoupper(trim((string) $filters['currency']))),
            )
            ->when(
                filled($filters['status'] ?? null),
                fn ($builder) => $builder->where('runs.status', (string) $filters['status']),
            )
            // A requested date range selects any closed period that overlaps it.
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('runs.period_end', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('runs.period_start', '<=', $filters['to']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('accounts.name', 'like', $search)
                        ->orWhere('branches.name', 'like', $search)
                        ->orWhere('branches.code', 'like', $search);
                });
            })
            ->orderBy('runs.period_start')
            ->orderBy('runs.period_end')
            ->orderBy('runs.id')
            ->select([
                'accounts.name as account_name',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'runs.period_start',
                'runs.period_end',
                'runs.currency',
                'runs.opening_statement_balance',
                'runs.statement_movement',
                'runs.calculated_statement_balance',
                'runs.closing_statement_balance',
                'runs.statement_difference',
                'runs.ledger_balance',
                'runs.ledger_difference',
                'runs.transaction_count',
                'runs.matched_count',
                'runs.unmatched_count',
                'runs.ignored_count',
                'runs.status',
                'runs.discrepancy_reason',
                'runs.closed_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'account_name' => (string) $row->account_name,
                'branch_code' => $row->branch_code,
                'branch_name' => $row->branch_name,
                'period_start' => (string) $row->period_start,
                'period_end' => (string) $row->period_end,
                'currency' => strtoupper((string) $row->currency),
                'opening_statement_balance' => Decimal::add('0.0000', (string) $row->opening_statement_balance),
                'statement_movement' => Decimal::add('0.0000', (string) $row->statement_movement),
                'calculated_statement_balance' => Decimal::add('0.0000', (string) $row->calculated_statement_balance),
                'closing_statement_balance' => Decimal::add('0.0000', (string) $row->closing_statement_balance),
                'statement_difference' => Decimal::add('0.0000', (string) $row->statement_difference),
                'ledger_balance' => Decimal::add('0.0000', (string) $row->ledger_balance),
                'ledger_difference' => Decimal::add('0.0000', (string) $row->ledger_difference),
                'transaction_count' => (int) $row->transaction_count,
                'matched_count' => (int) $row->matched_count,
                'unmatched_count' => (int) $row->unmatched_count,
                'ignored_count' => (int) $row->ignored_count,
                'status' => (string) $row->status,
                'discrepancy_reason' => $row->discrepancy_reason,
                'closed_at' => (string) $row->closed_at,
            ];
        }
    }
}
