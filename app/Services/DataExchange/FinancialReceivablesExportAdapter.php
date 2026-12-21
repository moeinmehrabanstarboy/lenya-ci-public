<?php

namespace App\Services\DataExchange;

use App\Support\Operations\Decimal;
use Illuminate\Support\Facades\DB;

final class FinancialReceivablesExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'financial_receivables';
    }

    public function label(): string
    {
        return 'اسناد دریافتنی';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'document_number' => 'شماره سند دریافتنی',
            'customer_name' => 'مشتری',
            'status' => 'وضعیت',
            'issue_date' => 'تاریخ صدور',
            'due_date' => 'سررسید',
            'currency' => 'ارز',
            'total_amount' => 'مبلغ کل',
            'received_amount' => 'مبلغ دریافت‌شده',
            'remaining_amount' => 'مانده',
            'base_total' => 'مبلغ به ارز مبنا',
            'exchange_rate' => 'نرخ تبدیل ثبت‌شده',
            'branch_name' => 'شعبه',
        ];
    }

    public function rows(int $tenantId, int $workspaceId, array $filters, ?array $allowedBranchIds): iterable
    {
        $query = DB::table('financial_receivables as documents')
            ->leftJoin('operations_parties as customers', function ($join): void {
                $join->on('customers.id', '=', 'documents.customer_party_id')
                    ->on('customers.tenant_id', '=', 'documents.tenant_id')
                    ->on('customers.workspace_id', '=', 'documents.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'documents.branch_id')
                    ->on('branches.tenant_id', '=', 'documents.tenant_id')
                    ->on('branches.workspace_id', '=', 'documents.workspace_id');
            })
            ->where('documents.tenant_id', $tenantId)
            ->where('documents.workspace_id', $workspaceId)
            ->when($allowedBranchIds !== null, fn ($q) => $q->whereIn('documents.branch_id', $allowedBranchIds))
            ->when(filled($filters['branch_id'] ?? null), fn ($q) => $q->where('documents.branch_id', (int) $filters['branch_id']))
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('documents.status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('documents.issue_date', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('documents.issue_date', '<=', $filters['to']))
            ->when(filled($filters['search'] ?? null), function ($q) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $q->where(function ($nested) use ($search): void {
                    $nested->where('documents.document_number', 'like', $search)
                        ->orWhere('customers.name', 'like', $search);
                });
            })
            ->orderBy('documents.id')
            ->select([
                'documents.document_number',
                'customers.name as customer_name',
                'documents.status',
                'documents.issue_date',
                'documents.due_date',
                'documents.currency',
                'documents.total_amount',
                'documents.received_amount',
                'documents.base_total',
                'documents.exchange_rate',
                'branches.name as branch_name',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'document_number' => (string) $row->document_number,
                'customer_name' => $row->customer_name,
                'status' => (string) $row->status,
                'issue_date' => (string) $row->issue_date,
                'due_date' => (string) $row->due_date,
                'currency' => (string) $row->currency,
                'total_amount' => (string) $row->total_amount,
                'received_amount' => (string) $row->received_amount,
                'remaining_amount' => Decimal::subtract(
                    (string) $row->total_amount,
                    (string) $row->received_amount,
                ),
                'base_total' => (string) $row->base_total,
                'exchange_rate' => $row->exchange_rate === null ? '' : (string) $row->exchange_rate,
                'branch_name' => $row->branch_name,
            ];
        }
    }
}
