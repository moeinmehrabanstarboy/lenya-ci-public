<?php

namespace App\Services\Financial;

use App\Support\Financial\CurrencyPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ResolveFinancialExchangeRate
{
    public function __construct(private readonly CurrencyPolicy $currencyPolicy) {}

    public function execute(
        int $tenantId,
        int $workspaceId,
        string $baseCurrency,
        string $quoteCurrency,
        string $effectiveOn,
    ): string {
        $baseCurrency = $this->currencyPolicy->assertCurrency($baseCurrency);
        $quoteCurrency = $this->currencyPolicy->assertCurrency($quoteCurrency);

        if ($baseCurrency === $quoteCurrency) {
            return '1.0000';
        }

        $record = DB::table('financial_exchange_rates')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('base_currency', $baseCurrency)
            ->where('quote_currency', $quoteCurrency)
            ->whereDate('effective_on', '<=', $effectiveOn)
            ->where(function ($query) use ($effectiveOn): void {
                $query->whereNull('expires_on')
                    ->orWhereDate('expires_on', '>=', $effectiveOn);
            })
            ->orderByDesc('effective_on')
            ->orderByDesc('revision')
            ->first(['rate']);

        if (! $record) {
            throw ValidationException::withMessages([
                'exchange_rate' => "برای تبدیل {$quoteCurrency} به {$baseCurrency} در تاریخ {$effectiveOn} نرخ ثبت‌شده‌ای وجود ندارد.",
            ]);
        }

        return $this->currencyPolicy->normalize((string) $record->rate, 4);
    }
}
