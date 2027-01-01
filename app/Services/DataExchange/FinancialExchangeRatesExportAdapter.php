<?php

namespace App\Services\DataExchange;

use App\Support\Operations\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class FinancialExchangeRatesExportAdapter implements ExportAdapter
{
    public function key(): string
    {
        return 'financial_exchange_rates';
    }

    public function label(): string
    {
        return 'سوابق نسخه‌دار نرخ ارز';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function columns(): array
    {
        return [
            'base_currency' => 'ارز مبنا',
            'quote_currency' => 'ارز تبدیل',
            'rate' => 'نرخ',
            'effective_on' => 'تاریخ اثر',
            'expires_on' => 'پایان اعتبار',
            'revision' => 'نسخه',
            'source' => 'نوع منبع',
            'source_reference' => 'مرجع منبع',
            'recorded_at' => 'زمان ثبت',
            'recorder_name' => 'ثبت‌کننده',
        ];
    }

    public function rows(
        int $tenantId,
        int $workspaceId,
        array $filters,
        ?array $allowedBranchIds,
    ): iterable {
        if ($allowedBranchIds !== null) {
            return [];
        }

        $query = DB::table('financial_exchange_rates as rates')
            ->leftJoin('users as recorders', 'recorders.id', '=', 'rates.recorded_by')
            ->where('rates.tenant_id', $tenantId)
            ->where('rates.workspace_id', $workspaceId)
            ->when(
                filled($filters['base_currency'] ?? null),
                fn ($builder) => $builder->where('rates.base_currency', strtoupper(trim((string) $filters['base_currency']))),
            )
            ->when(
                filled($filters['quote_currency'] ?? null),
                fn ($builder) => $builder->where('rates.quote_currency', strtoupper(trim((string) $filters['quote_currency']))),
            )
            ->when(
                filled($filters['source'] ?? null),
                fn ($builder) => $builder->where('rates.source', (string) $filters['source']),
            )
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('rates.effective_on', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('rates.effective_on', '<=', $filters['to']),
            )
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.trim((string) $filters['search']).'%';
                $builder->where(function ($nested) use ($search): void {
                    $nested->where('rates.base_currency', 'like', $search)
                        ->orWhere('rates.quote_currency', 'like', $search)
                        ->orWhere('rates.source_reference', 'like', $search);
                });
            })
            ->orderBy('rates.base_currency')
            ->orderBy('rates.quote_currency')
            ->orderBy('rates.effective_on')
            ->orderBy('rates.revision')
            ->select([
                'rates.base_currency',
                'rates.quote_currency',
                'rates.rate',
                'rates.effective_on',
                'rates.expires_on',
                'rates.revision',
                'rates.source',
                'rates.source_reference',
                'rates.recorded_at',
                'recorders.name as recorder_name',
            ]);

        foreach ($query->cursor() as $row) {
            yield [
                'base_currency' => strtoupper((string) $row->base_currency),
                'quote_currency' => strtoupper((string) $row->quote_currency),
                'rate' => Decimal::add('0.0000', (string) $row->rate),
                'effective_on' => CarbonImmutable::parse((string) $row->effective_on)->toDateString(),
                'expires_on' => $row->expires_on === null
                    ? null
                    : CarbonImmutable::parse((string) $row->expires_on)->toDateString(),
                'revision' => (int) $row->revision,
                'source' => (string) $row->source,
                'source_reference' => $row->source_reference,
                'recorded_at' => (string) $row->recorded_at,
                'recorder_name' => $row->recorder_name,
            ];
        }
    }
}
