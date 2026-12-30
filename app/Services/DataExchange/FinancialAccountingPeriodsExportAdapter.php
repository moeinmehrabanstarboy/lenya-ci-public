<?php

namespace App\Services\DataExchange;

use Illuminate\Support\Facades\DB;
use App\Services\Financial\FinancialAccountingPeriodSnapshotHash;
use Illuminate\Validation\ValidationException;

final class FinancialAccountingPeriodsExportAdapter implements ExportAdapter
{
    public function __construct(
        private readonly FinancialAccountingPeriodSnapshotHash $snapshotHashes,
    ) {}

    public function key(): string
    {
        return 'financial_accounting_periods';
    }

    public function label(): string
    {
        return 'Snapshot دوره‌های حسابداری بسته‌شده';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'period_start' => 'شروع دوره',
            'period_end' => 'پایان دوره',
            'currency' => 'ارز',
            'entry_count' => 'تعداد ثبت‌ها',
            'line_count' => 'تعداد خطوط',
            'debit_total' => 'جمع بدهکار',
            'credit_total' => 'جمع بستانکار',
            'snapshot_hash' => 'هش Snapshot',
            'closed_by_name' => 'بسته‌شده توسط',
            'closed_at' => 'زمان بستن',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        // Accounting closures are Workspace-wide financial evidence.
        if ($allowedBranchIds !== null) {
            return [];
        }

        $query = DB::table('financial_accounting_period_closures as periods')
            ->leftJoin('users as actors', 'actors.id', '=', 'periods.closed_by')
            ->where('periods.tenant_id', $tenantId)
            ->where('periods.workspace_id', $workspaceId)
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('periods.period_end', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('periods.period_start', '<=', $filters['to']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('actors.name', 'like', $search)
                        ->orWhere('periods.period_start', 'like', $search)
                        ->orWhere('periods.period_end', 'like', $search);
                });
            })
            ->orderBy('periods.period_start')
            ->orderBy('periods.id')
            ->select([
                'periods.period_start',
                'periods.period_end',
                'periods.currency_totals',
                'periods.entry_count',
                'periods.line_count',
                'periods.snapshot_hash',
                'periods.closed_at',
                'actors.name as closed_by_name',
            ])
            ->cursor();

        foreach ($query as $period) {
            if (! $this->snapshotHashes->verify([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'period_start' => (string) $period->period_start,
                'period_end' => (string) $period->period_end,
                'entry_count' => (int) $period->entry_count,
                'line_count' => (int) $period->line_count,
                'currency_totals' => $period->currency_totals,
                'snapshot_hash' => (string) $period->snapshot_hash,
            ])) {
                throw ValidationException::withMessages([
                    'resource_key' => 'هش Snapshot دوره حسابداری معتبر نیست؛ خروجی برای جلوگیری از تحویل داده ناسازگار متوقف شد.',
                ]);
            }

            $totals = is_array($period->currency_totals)
                ? $period->currency_totals
                : (json_decode((string) $period->currency_totals, true) ?: []);

            if ($totals === []) {
                yield [
                    'period_start' => (string) $period->period_start,
                    'period_end' => (string) $period->period_end,
                    'currency' => '',
                    'entry_count' => (int) $period->entry_count,
                    'line_count' => (int) $period->line_count,
                    'debit_total' => '0.0000',
                    'credit_total' => '0.0000',
                    'snapshot_hash' => (string) $period->snapshot_hash,
                    'closed_by_name' => $period->closed_by_name,
                    'closed_at' => (string) $period->closed_at,
                ];

                continue;
            }

            foreach ($totals as $total) {
                if (! is_array($total)
                    || ! is_string($total['currency'] ?? null)
                    || ! is_string($total['debit_total'] ?? null)
                    || ! is_string($total['credit_total'] ?? null)) {
                    continue;
                }

                yield [
                    'period_start' => (string) $period->period_start,
                    'period_end' => (string) $period->period_end,
                    'currency' => strtoupper($total['currency']),
                    'entry_count' => (int) $period->entry_count,
                    'line_count' => (int) $period->line_count,
                    'debit_total' => $total['debit_total'],
                    'credit_total' => $total['credit_total'],
                    'snapshot_hash' => (string) $period->snapshot_hash,
                    'closed_by_name' => $period->closed_by_name,
                    'closed_at' => (string) $period->closed_at,
                ];
            }
        }
    }
}
