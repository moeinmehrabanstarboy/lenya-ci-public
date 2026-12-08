<?php

namespace App\Support\Financial;

use App\Support\Operations\Decimal;
use Illuminate\Validation\ValidationException;

final class CurrencyPolicy
{
    private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF', 'IRR'];

    private const THREE_DECIMAL = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    private const FOUR_DECIMAL = ['CLF', 'UYW'];

    public function precision(string $currency, ?int $organizationPrecision = null): int
    {
        $currency = strtoupper(trim($currency));

        if ($organizationPrecision !== null) {
            return max(0, min(4, $organizationPrecision));
        }

        if (in_array($currency, self::ZERO_DECIMAL, true)) {
            return 0;
        }

        if (in_array($currency, self::THREE_DECIMAL, true)) {
            return 3;
        }

        if (in_array($currency, self::FOUR_DECIMAL, true)) {
            return 4;
        }

        return 2;
    }

    public function normalize(string|int $amount, int $precision = 4, string $mode = 'half_up'): string
    {
        $raw = trim((string) $amount);

        if (! preg_match('/^(-?)(0|[1-9][0-9]{0,15})(?:\.([0-9]{1,4}))?$/', $raw, $matches)) {
            throw ValidationException::withMessages([
                'amount' => 'مبلغ باید عدد دقیق و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        if ($precision < 0 || $precision > 4 || ! in_array($mode, ['half_up', 'half_even', 'down', 'up'], true)) {
            throw ValidationException::withMessages([
                'rounding_mode' => 'سیاست گردکردن مبلغ معتبر نیست.',
            ]);
        }

        $negative = ($matches[1] ?? '') === '-';
        $whole = $matches[2];
        $fraction = str_pad($matches[3] ?? '', 4, '0');
        $kept = substr($fraction, 0, $precision);
        $discarded = substr($fraction, $precision);
        $lastKept = $precision > 0
            ? (int) substr($kept, -1)
            : (int) substr($whole, -1);

        $hasRemainder = trim($discarded, '0') !== '';
        $firstDiscarded = $discarded === '' ? 0 : (int) $discarded[0];
        $discardedTailNonZero = $discarded !== '' && trim(substr($discarded, 1), '0') !== '';

        $increment = match ($mode) {
            'down' => false,
            'up' => $hasRemainder,
            'half_even' => $firstDiscarded > 5
                || ($firstDiscarded === 5 && ($discardedTailNonZero || ($lastKept % 2) === 1)),
            default => $firstDiscarded >= 5,
        };

        $base = $whole.'.'.str_pad($kept, $precision, '0').str_repeat('0', 4 - $precision);

        if ($increment) {
            $step = match ($precision) {
                0 => '1.0000',
                1 => '0.1000',
                2 => '0.0100',
                3 => '0.0010',
                default => '0.0001',
            };
            $base = Decimal::add($base, $step);
        }

        return $negative && Decimal::compare($base, '0.0000') !== 0 ? '-'.$base : $base;
    }

    public function toBase(
        string|int $amount,
        string|int $exchangeRate,
        int $basePrecision,
        string $roundingMode = 'half_up',
    ): string {
        if (Decimal::compare((string) $exchangeRate, '0') <= 0) {
            throw ValidationException::withMessages([
                'exchange_rate' => 'نرخ تبدیل باید بزرگ‌تر از صفر باشد.',
            ]);
        }

        return $this->normalize(
            Decimal::multiply((string) $amount, (string) $exchangeRate),
            $basePrecision,
            $roundingMode,
        );
    }

    public function assertCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw ValidationException::withMessages([
                'currency' => 'کد ارز باید سه حرف بزرگ باشد.',
            ]);
        }

        return $currency;
    }
}
