<?php

namespace App\Services\DataExchange;

use App\Support\Financial\CurrencyPolicy;
use App\Support\Operations\Decimal;
use Illuminate\Support\Facades\DB;

final class FinancialReceivablesExportAdapter implements ExportAdapter
{
    public function __construct(private readonly CurrencyPolicy $currencyPolicy) {}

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
            'credited_amount' => 'بستانکاری اعمال‌شده',
            'remaining_amount' => 'مانده',
            'base_currency' => 'ارز مبنا',
            'base_total' => 'مبلغ کل به ارز مبنا',
            'base_remaining_amount' => 'مانده به ارز مبنا',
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
            ->leftJoin('organizations', function ($join): void {
                $join->on('organizations.tenant_id', '=', 'documents.tenant_id')
                    ->on('organizations.workspace_id', '=', 'documents.workspace_id');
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
                'documents.credited_amount',
                'documents.base_total',
                'documents.exchange_rate',
                'organizations.currency as base_currency',
                'organizations.currency_precision as base_currency_precision',
                'organizations.rounding_mode as base_rounding_mode',
                'branches.name as branch_name',
            ]);

        foreach ($query->cursor() as $row) {
            $creditedAmount = Decimal::add('0.0000', (string) ($row->credited_amount ?? '0.0000'));
            $remainingAmount = Decimal::subtract(
                Decimal::subtract((string) $row->total_amount, (string) $row->received_amount),
                $creditedAmount,
            );

            yield [
                'document_number' => (string) $row->document_number,
                'customer_name' => $row->customer_name,
                'status' => (string) $row->status,
                'issue_date' => (string) $row->issue_date,
                'due_date' => (string) $row->due_date,
                'currency' => (string) $row->currency,
                'total_amount' => (string) $row->total_amount,
                'received_amount' => (string) $row->received_amount,
                'credited_amount' => $creditedAmount,
                'remaining_amount' => $remainingAmount,
                'base_currency' => $row->base_currency === null ? '' : strtoupper((string) $row->base_currency),
                'base_total' => $row->base_total === null ? '' : (string) $row->base_total,
                'base_remaining_amount' => $this->baseRemainingAmount(
                    $row,
                    $remainingAmount,
                ) ?? '',
                'exchange_rate' => $row->exchange_rate === null ? '' : (string) $row->exchange_rate,
                'branch_name' => $row->branch_name,
            ];
        }
    }
    /**
     * Revalue only from the document's own immutable rate/base-total snapshot.
     * Same-currency legacy rows are safe at 1:1; old foreign rows without a
     * historical conversion remain blank instead of using today's rate.
     */
    private function baseRemainingAmount(object $row, string $remainingAmount): ?string
    {
        $baseCurrency = strtoupper((string) ($row->base_currency ?? ''));
        $documentCurrency = strtoupper((string) $row->currency);

        if ($baseCurrency === '') {
            return null;
        }

        $precision = $row->base_currency_precision !== null
            ? (int) $row->base_currency_precision
            : $this->currencyPolicy->precision($baseCurrency);
        $roundingMode = is_string($row->base_rounding_mode) && $row->base_rounding_mode !== ''
            ? $row->base_rounding_mode
            : 'half_up';

        if ($documentCurrency === $baseCurrency) {
            return $this->currencyPolicy->toBase($remainingAmount, '1.0000', $precision, $roundingMode);
        }

        if ($row->exchange_rate !== null && Decimal::compare((string) $row->exchange_rate, '0') > 0) {
            return $this->currencyPolicy->toBase(
                $remainingAmount,
                (string) $row->exchange_rate,
                $precision,
                $roundingMode,
            );
        }

        if ($row->base_total !== null && Decimal::compare((string) $row->total_amount, '0') > 0) {
            return $this->currencyPolicy->normalize(
                Decimal::multiplyDivide(
                    (string) $row->base_total,
                    $remainingAmount,
                    (string) $row->total_amount,
                ),
                $precision,
                $roundingMode,
            );
        }

        return null;
    }

}
