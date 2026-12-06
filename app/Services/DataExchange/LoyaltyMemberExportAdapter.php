<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class LoyaltyMemberExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'loyalty_members';
    }

    public function label(): string
    {
        return 'اعضای باشگاه مشتریان';
    }

    public function permission(): string
    {
        return 'operations.view';
    }

    public function columns(): array
    {
        return [
            'member_number' => 'شماره عضویت',
            'customer_name' => 'نام مشتری',
            'tier_name' => 'سطح وفاداری',
            'status' => 'وضعیت عضویت',
            'points_balance' => 'مانده امتیاز',
            'lifetime_points_earned' => 'امتیاز کسب‌شده',
            'lifetime_points_redeemed' => 'امتیاز مصرف‌شده',
            'lifetime_spend' => 'مبلغ خرید مادام‌العمر',
            'joined_at' => 'تاریخ عضویت',
        ];
    }

    public function rows(int $tenantId, int $workspaceId, array $filters, ?array $allowedBranchIds): iterable
    {
        // Loyalty memberships are Workspace-wide until branch ownership exists.
        if ($allowedBranchIds !== null) {
            return [];
        }

        $query = DB::table('loyalty_memberships as memberships')
            ->join('operations_parties as parties', function ($join): void {
                $join->on('parties.id', '=', 'memberships.party_id')
                    ->on('parties.tenant_id', '=', 'memberships.tenant_id')
                    ->on('parties.workspace_id', '=', 'memberships.workspace_id');
            })
            ->leftJoin('loyalty_tiers as tiers', function ($join): void {
                $join->on('tiers.id', '=', 'memberships.tier_id')
                    ->on('tiers.tenant_id', '=', 'memberships.tenant_id')
                    ->on('tiers.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenantId)
            ->where('memberships.workspace_id', $workspaceId)
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('memberships.status', $filters['status']))
            ->when(filled($filters['search'] ?? null), function ($q) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $q->where(function ($nested) use ($search): void {
                    $nested->where('parties.name', 'like', $search)
                        ->orWhere('memberships.member_number', 'like', $search);
                });
            })
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('memberships.joined_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('memberships.joined_at', '<=', $filters['to']))
            ->select([
                'memberships.member_number',
                'parties.name as customer_name',
                'tiers.name as tier_name',
                'memberships.status',
                'memberships.points_balance',
                'memberships.lifetime_points_earned',
                'memberships.lifetime_points_redeemed',
                'memberships.lifetime_spend',
                'memberships.joined_at',
            ])
            ->orderBy('memberships.id');

        foreach ($query->cursor() as $row) {
            yield [
                'member_number' => $row->member_number,
                'customer_name' => $row->customer_name,
                'tier_name' => $row->tier_name ?? '',
                'status' => $row->status,
                'points_balance' => (int) $row->points_balance,
                'lifetime_points_earned' => (int) $row->lifetime_points_earned,
                'lifetime_points_redeemed' => (int) $row->lifetime_points_redeemed,
                'lifetime_spend' => (string) $row->lifetime_spend,
                'joined_at' => $row->joined_at,
            ];
        }
    }
}
