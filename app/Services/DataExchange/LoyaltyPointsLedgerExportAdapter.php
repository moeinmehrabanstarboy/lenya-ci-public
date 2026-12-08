<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class LoyaltyPointsLedgerExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'loyalty_points_ledger';
    }

    public function label(): string
    {
        return 'دفتر گردش امتیاز وفاداری';
    }

    public function permission(): string
    {
        return 'operations.view';
    }

    public function columns(): array
    {
        return [
            'entry_id' => 'شناسه ردیف دفتر امتیاز',
            'member_number' => 'شماره عضویت',
            'customer_name' => 'نام مشتری',
            'entry_type' => 'نوع رویداد',
            'points_delta' => 'تغییر امتیاز',
            'balance_after' => 'مانده پس از رویداد',
            'source_type' => 'نوع منبع',
            'source_id' => 'شناسه منبع',
            'reverses_entry_id' => 'شناسه ردیف برگشت',
            'expires_at' => 'تاریخ انقضا',
            'occurred_at' => 'زمان وقوع',
        ];
    }

    public function rows(int $tenantId, int $workspaceId, array $filters, ?array $allowedBranchIds): iterable
    {
        // The loyalty ledger has no branch ownership and must remain fail-closed.
        if ($allowedBranchIds !== null) {
            return [];
        }

        $query = DB::table('loyalty_points_ledger as ledger')
            ->join('loyalty_memberships as memberships', function ($join): void {
                $join->on('memberships.id', '=', 'ledger.membership_id')
                    ->on('memberships.tenant_id', '=', 'ledger.tenant_id')
                    ->on('memberships.workspace_id', '=', 'ledger.workspace_id');
            })
            ->join('operations_parties as parties', function ($join): void {
                $join->on('parties.id', '=', 'memberships.party_id')
                    ->on('parties.tenant_id', '=', 'memberships.tenant_id')
                    ->on('parties.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('ledger.tenant_id', $tenantId)
            ->where('ledger.workspace_id', $workspaceId)
            ->when(filled($filters['search'] ?? null), function ($q) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $q->where(function ($nested) use ($search): void {
                    $nested->where('parties.name', 'like', $search)
                        ->orWhere('memberships.member_number', 'like', $search);
                });
            })
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('ledger.occurred_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('ledger.occurred_at', '<=', $filters['to']))
            ->select([
                'ledger.id as entry_id',
                'memberships.member_number',
                'parties.name as customer_name',
                'ledger.entry_type',
                'ledger.points_delta',
                'ledger.balance_after',
                'ledger.source_type',
                'ledger.source_id',
                'ledger.reverses_entry_id',
                'ledger.expires_at',
                'ledger.occurred_at',
            ])
            ->orderBy('ledger.id');

        foreach ($query->cursor() as $row) {
            yield [
                'entry_id' => (int) $row->entry_id,
                'member_number' => $row->member_number,
                'customer_name' => $row->customer_name,
                'entry_type' => $row->entry_type,
                'points_delta' => (int) $row->points_delta,
                'balance_after' => (int) $row->balance_after,
                'source_type' => $row->source_type,
                'source_id' => $row->source_id === null ? null : (int) $row->source_id,
                'reverses_entry_id' => $row->reverses_entry_id === null ? null : (int) $row->reverses_entry_id,
                'expires_at' => $row->expires_at,
                'occurred_at' => $row->occurred_at,
            ];
        }
    }
}
