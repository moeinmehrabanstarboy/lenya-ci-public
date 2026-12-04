<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class PartyExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'parties';
    }

    public function label(): string
    {
        return 'مشتریان و تأمین‌کنندگان';
    }

    public function permission(): string
    {
        return 'operations.view';
    }

    public function columns(): array
    {
        return [
            'code' => 'کد',
            'name' => 'نام',
            'type' => 'نوع',
            'phone' => 'تلفن',
            'email' => 'ایمیل',
            'status' => 'وضعیت',
            'created_at' => 'تاریخ ثبت',
        ];
    }

    public function rows(int $tenantId, int $workspaceId, array $filters, ?array $allowedBranchIds): iterable
    {
        if ($allowedBranchIds !== null && $allowedBranchIds === []) {
            return [];
        }

        // Partner records are Workspace-wide. Branch-only members cannot export the global directory.
        if ($allowedBranchIds !== null) {
            return [];
        }

        $query = DB::table('operations_parties')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('status', $filters['status']))
            ->when(filled($filters['type'] ?? null), fn ($q) => $q->whereIn('type', [$filters['type'], 'both']))
            ->when(filled($filters['search'] ?? null), fn ($q) => $q->where('name', 'like', '%'.$filters['search'].'%'))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('created_at', '<=', $filters['to']))
            ->orderBy('id');

        foreach ($query->cursor() as $row) {
            yield [
                'code' => $row->code,
                'name' => $row->name,
                'type' => $row->type,
                'phone' => $row->phone,
                'email' => $row->email,
                'status' => $row->status,
                'created_at' => $row->created_at,
            ];
        }
    }
}
