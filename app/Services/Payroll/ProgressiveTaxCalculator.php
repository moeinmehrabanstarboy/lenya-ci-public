<?php

namespace App\Services\Payroll;

use App\Support\Financial\CurrencyPolicy;
use App\Support\Operations\Decimal;
use Illuminate\Validation\ValidationException;

final class ProgressiveTaxCalculator
{
    public function __construct(
        private readonly CurrencyPolicy $currencyPolicy,
    ) {}

    /**
     * Calculate progressive tax from an explicitly configured, versioned rule.
     * Bracket upper limits are cumulative income limits (including exemption).
     * The final bracket must have a null upper limit.
     *
     * @param  array<int, array{up_to: string|int|null, rate: string|int}>  $brackets
     */
    public function calculate(
        string|int $income,
        string|int $exemption,
        array $brackets,
        int $precision = 4,
        string $roundingMode = 'half_up',
    ): string {
        $incomeAmount = $this->amount($income, 'income');
        $exemptionAmount = $this->amount($exemption, 'exemption');

        if (Decimal::compare($incomeAmount, $exemptionAmount) <= 0) {
            return $this->currencyPolicy->normalize('0', $precision, $roundingMode);
        }

        if ($brackets === []) {
            throw ValidationException::withMessages([
                'brackets' => 'برای محاسبه پلکانی، دست‌کم یک پله مالیاتی لازم است.',
            ]);
        }

        $previousLimit = $exemptionAmount;
        $normalizedBrackets = [];
        $bracketCount = count($brackets);

        foreach (array_values($brackets) as $index => $bracket) {
            if (! is_array($bracket) || ! array_key_exists('rate', $bracket)) {
                throw ValidationException::withMessages([
                    'brackets' => 'ساختار یکی از پله‌های مالیاتی معتبر نیست.',
                ]);
            }

            $rate = $this->amount($bracket['rate'], 'brackets');
            if (Decimal::compare($rate, '1') > 0) {
                throw ValidationException::withMessages([
                    'brackets' => 'نرخ هر پله باید بین صفر و یک باشد.',
                ]);
            }

            $upperLimit = $bracket['up_to'] ?? null;
            if ($upperLimit !== null) {
                $upperLimit = $this->amount($upperLimit, 'brackets');

                if (Decimal::compare($upperLimit, $previousLimit) <= 0) {
                    throw ValidationException::withMessages([
                        'brackets' => 'حد بالای پله‌های مالیاتی باید صعودی و بزرگ‌تر از معافیت باشد.',
                    ]);
                }

                $previousLimit = $upperLimit;
            } elseif ($index !== $bracketCount - 1) {
                throw ValidationException::withMessages([
                    'brackets' => 'پله بدون سقف باید آخرین پله مالیاتی باشد.',
                ]);
            }

            $normalizedBrackets[] = [
                'up_to' => $upperLimit,
                'rate' => $rate,
            ];
        }

        if ($normalizedBrackets[array_key_last($normalizedBrackets)]['up_to'] !== null) {
            throw ValidationException::withMessages([
                'brackets' => 'آخرین پله مالیاتی باید سقف نامحدود داشته باشد.',
            ]);
        }

        $tax = '0.0000';
        $lowerLimit = $exemptionAmount;

        foreach ($normalizedBrackets as $bracket) {
            $upperLimit = $bracket['up_to'];
            $bandEnd = $upperLimit === null || Decimal::compare($incomeAmount, $upperLimit) < 0
                ? $incomeAmount
                : $upperLimit;

            if (Decimal::compare($bandEnd, $lowerLimit) > 0) {
                $bandAmount = Decimal::subtract($bandEnd, $lowerLimit);
                $tax = Decimal::add($tax, Decimal::multiply($bandAmount, $bracket['rate']));
            }

            if ($upperLimit === null || Decimal::compare($incomeAmount, $upperLimit) <= 0) {
                break;
            }

            $lowerLimit = $upperLimit;
        }

        return $this->currencyPolicy->normalize($tax, $precision, $roundingMode);
    }

    private function amount(mixed $value, string $field): string
    {
        if ((! is_string($value) && ! is_int($value))
            || preg_match('/^(0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', (string) $value) !== 1) {
            throw ValidationException::withMessages([
                $field => 'مبلغ یا نرخ باید عدد غیرمنفی و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        return $this->currencyPolicy->normalize((string) $value, 4, 'down');
    }
}
