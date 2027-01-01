<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class LedgerExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'ledger';
    }

    public function label(): string
    {
        return 'گردش دفترکل مجاز';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'type' => 'نوع تراکنش',
            'amount' => 'مبلغ',
            'currency' => 'ارز تراکنش',
            'base_currency' => 'ارز مبنا',
            'exchange_rate' => 'نرخ تاریخی تبدیل',
            'base_amount' => 'مبلغ معادل ارز مبنا',
            'description' => 'شرح',
            'occurred_at' => 'تاریخ وقوع',
            'branch_name' => 'شعبه',
            'creator_name' => 'ثبت‌کننده',
        ];
    }

    public function rows(int $tenantId, int $workspaceId, array $filters, ?array $allowedBranchIds): iterable
    {
        $query = DB::table('ledger_entries as entries')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'entries.branch_id')
                    ->on('branches.tenant_id', '=', 'entries.tenant_id')
                    ->on('branches.workspace_id', '=', 'entries.workspace_id');
            })
            ->leftJoin('users', 'users.id', '=', 'entries.created_by')
            ->where('entries.tenant_id', $tenantId)
            ->where('entries.workspace_id', $workspaceId)
            ->when($allowedBranchIds !== null, fn ($q) => $q->whereIn('entries.branch_id', $allowedBranchIds))
            ->when(filled($filters['branch_id'] ?? null), fn ($q) => $q->where('entries.branch_id', (int) $filters['branch_id']))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('entries.occurred_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('entries.occurred_at', '<=', $filters['to']))
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('entries.type', $filters['status']))
            ->orderBy('entries.id')
            ->select([
                'entries.type',
                'entries.amount',
                'entries.currency',
                'entries.base_currency',
                'entries.exchange_rate',
                'entries.base_amount',
                'entries.description',
                'entries.occurred_at',
                'branches.name as branch_name',
                'users.name as creator_name',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'type' => $row->type,
                'amount' => (string) $row->amount,
                'currency' => $row->currency,
                'base_currency' => $row->base_currency,
                'exchange_rate' => $row->exchange_rate !== null ? (string) $row->exchange_rate : null,
                'base_amount' => $row->base_amount !== null ? (string) $row->base_amount : null,
                'description' => $row->description,
                'occurred_at' => $row->occurred_at,
                'branch_name' => $row->branch_name,
                'creator_name' => $row->creator_name,
            ];
        }
    }
}
