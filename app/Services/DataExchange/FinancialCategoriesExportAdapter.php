<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;

final class FinancialCategoriesExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'financial_categories';
    }

    public function label(): string
    {
        return 'دسته‌های مالی درآمد و هزینه';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'type' => 'نوع',
            'name' => 'نام دسته',
            'icon' => 'آیکون',
            'color' => 'رنگ',
            'is_active' => 'فعال',
            'template_key' => 'کلید الگو',
            'created_at' => 'تاریخ ثبت',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        // Financial categories are Workspace-wide reference data. A branch-only
        // actor must not export the entire Workspace category directory.
        if ($allowedBranchIds !== null) {
            return [];
        }

        $query = DB::table('financial_categories')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->when(
                filled($filters['type'] ?? null)
                    && in_array($filters['type'], ['income', 'expense'], true),
                fn ($builder) => $builder->where('type', $filters['type']),
            )
            ->when(
                isset($filters['is_active']) && $filters['is_active'] !== '',
                fn ($builder) => $builder->where('is_active', (bool) $filters['is_active']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('name', 'like', $search)
                        ->orWhere('template_key', 'like', $search);
                });
            })
            ->when(filled($filters['from'] ?? null), fn ($builder) => $builder->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($builder) => $builder->whereDate('created_at', '<=', $filters['to']))
            ->orderBy('type')
            ->orderBy('name')
            ->orderBy('id')
            ->select([
                'type',
                'name',
                'icon',
                'color',
                'is_active',
                'template_key',
                'created_at',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'type' => (string) $row->type,
                'name' => (string) $row->name,
                'icon' => $row->icon,
                'color' => $row->color,
                'is_active' => (bool) $row->is_active ? 1 : 0,
                'template_key' => $row->template_key,
                'created_at' => (string) $row->created_at,
            ];
        }
    }
}
