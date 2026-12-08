<?php

namespace App\Services\Payroll;

use App\Support\Financial\CurrencyPolicy;
use App\Support\Operations\Decimal;
use Illuminate\Validation\ValidationException;

final class CalculatePayrollAmounts
{
    public function __construct(
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly ProgressiveTaxCalculator $taxCalculator,
    ) {}

    /**
     * Calculate a single employee's payroll amounts using caller-supplied,
     * reviewed rule snapshots. No statutory rate or threshold is embedded here.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *   currency: string,
     *   gross_total: string,
     *   deduction_total: string,
     *   tax_total: string,
     *   employee_insurance_total: string,
     *   employer_insurance_total: string,
     *   net_total: string,
     *   employer_total_cost: string,
     *   taxable_income: string,
     *   insurable_income: string,
     *   lines: list<array<string, string|bool>>
     * }
     */
    public function execute(array $data): array
    {
        $currency = $this->currencyPolicy->assertCurrency((string) ($data['currency'] ?? ''));
        $precision = isset($data['precision'])
            ? (int) $data['precision']
            : $this->currencyPolicy->precision($currency);
        $roundingMode = (string) ($data['rounding_mode'] ?? 'half_up');

        if ($precision < 0 || $precision > 4
            || ! in_array($roundingMode, ['half_up', 'half_even', 'down', 'up'], true)) {
            throw ValidationException::withMessages([
                'rounding_mode' => 'دقت و روش گردکردن ارز معتبر نیست.',
            ]);
        }

        $taxRules = $data['tax_rules'] ?? null;
        $insuranceRules = $data['insurance_rules'] ?? null;

        if (! is_array($taxRules) || ! is_array($insuranceRules)
            || (! is_string($taxRules['exemption'] ?? null) && ! is_int($taxRules['exemption'] ?? null))
            || ! is_array($taxRules['brackets'] ?? null)) {
            throw ValidationException::withMessages([
                'rules' => 'نسخه معتبر قواعد مالیات و بیمه برای محاسبه الزامی است.',
            ]);
        }

        $baseSalary = $this->normalizeAmount($data['base_salary'] ?? null, $precision, $roundingMode, 'base_salary');
        if (Decimal::compare($baseSalary, '0') <= 0) {
            throw ValidationException::withMessages([
                'base_salary' => 'حقوق پایه باید بزرگ‌تر از صفر باشد.',
            ]);
        }

        $baseSalaryTaxable = $taxRules['base_salary_taxable'] ?? null;
        $baseSalaryInsurable = $insuranceRules['base_salary_insurable'] ?? null;
        if (! is_bool($baseSalaryTaxable) || ! is_bool($baseSalaryInsurable)) {
            throw ValidationException::withMessages([
                'rules' => 'شمول حقوق پایه در مالیات و بیمه باید در قواعد تأییدشده مشخص باشد.',
            ]);
        }

        $lines = [[
            'component_code' => 'BASE_SALARY',
            'description' => 'حقوق پایه',
            'line_type' => 'earning',
            'amount' => $baseSalary,
            'is_taxable' => $baseSalaryTaxable,
            'is_insurable' => $baseSalaryInsurable,
        ]];

        $grossTotal = $baseSalary;
        $taxableIncome = $baseSalaryTaxable ? $baseSalary : '0.0000';
        $insurableIncome = $baseSalaryInsurable ? $baseSalary : '0.0000';

        $earnings = $data['earnings'] ?? [];
        if (! is_array($earnings) || count($earnings) > 100) {
            throw ValidationException::withMessages([
                'earnings' => 'فهرست مزایا و فوق‌العاده‌ها معتبر نیست.',
            ]);
        }

        foreach (array_values($earnings) as $earning) {
            $line = $this->normalizeComponent($earning, $precision, $roundingMode, 'earnings');
            $line['line_type'] = 'earning';
            $lines[] = $line;
            $grossTotal = Decimal::add($grossTotal, $line['amount']);

            if ($line['is_taxable']) {
                $taxableIncome = Decimal::add($taxableIncome, $line['amount']);
            }
            if ($line['is_insurable']) {
                $insurableIncome = Decimal::add($insurableIncome, $line['amount']);
            }
        }

        $deductions = $data['deductions'] ?? [];
        if (! is_array($deductions) || count($deductions) > 100) {
            throw ValidationException::withMessages([
                'deductions' => 'فهرست کسورات معتبر نیست.',
            ]);
        }

        $deductionTotal = '0.0000';
        foreach (array_values($deductions) as $deduction) {
            $line = $this->normalizeComponent($deduction, $precision, $roundingMode, 'deductions');
            $line['line_type'] = 'deduction';
            $line['is_taxable'] = false;
            $line['is_insurable'] = false;
            $lines[] = $line;
            $deductionTotal = Decimal::add($deductionTotal, $line['amount']);
        }

        $taxBasis = $taxRules['basis'] ?? null;
        if (! in_array($taxBasis, ['period', 'year_to_date'], true)) {
            throw ValidationException::withMessages([
                'tax_rules.basis' => 'مبنای محاسبه مالیات باید در قواعد نسخه‌دار تعیین شود.',
            ]);
        }

        $taxableIncomeForRules = $taxableIncome;
        $taxAlreadyPaid = '0.0000';
        if ($taxBasis === 'year_to_date') {
            $taxableIncomeForRules = $this->normalizeAmount(
                $data['taxable_income_ytd'] ?? null,
                $precision,
                $roundingMode,
                'taxable_income_ytd',
            );
            if (! array_key_exists('taxable_income_ytd', $data)
                || ! array_key_exists('tax_paid_ytd', $data)
                || $data['taxable_income_ytd'] === null
                || $data['tax_paid_ytd'] === null) {
                throw ValidationException::withMessages([
                    'taxable_income_ytd' => 'برای مالیات تجمعی، درآمد مشمول مالیات از ابتدای سال تا پایان دوره جاری (با احتساب همین دوره) الزامی است.',
                    'tax_paid_ytd' => 'مالیات کسرشده در دوره‌های قبلی همان سال را صریح وارد کنید؛ اگر پرداختی قبلی ندارید مقدار صفر را وارد کنید.',
                ]);
            }

            $taxAlreadyPaid = $this->normalizeAmount(
                $data['tax_paid_ytd'],
                $precision,
                $roundingMode,
                'tax_paid_ytd',
            );

            if (Decimal::compare($taxableIncomeForRules, $taxableIncome) < 0) {
                throw ValidationException::withMessages([
                    'taxable_income_ytd' => 'درآمد مشمول مالیات تجمعی نمی‌تواند کمتر از درآمد دوره جاری باشد.',
                ]);
            }
        }

        $taxLiability = $this->taxCalculator->calculate(
            $taxableIncomeForRules,
            $taxRules['exemption'],
            $taxRules['brackets'],
            $precision,
            $roundingMode,
        );
        $taxTotal = Decimal::compare($taxLiability, $taxAlreadyPaid) > 0
            ? Decimal::subtract($taxLiability, $taxAlreadyPaid)
            : '0.0000';
        $taxTotal = $this->currencyPolicy->normalize($taxTotal, $precision, $roundingMode);

        $employeeRate = $this->normalizeRate($insuranceRules['employee_rate'] ?? null, 'insurance_rules.employee_rate');
        $employerRate = $this->normalizeRate($insuranceRules['employer_rate'] ?? null, 'insurance_rules.employer_rate');

        if (array_key_exists('insurable_ceiling', $insuranceRules) && $insuranceRules['insurable_ceiling'] !== null) {
            $ceiling = $this->normalizeAmount(
                $insuranceRules['insurable_ceiling'],
                $precision,
                $roundingMode,
                'insurance_rules.insurable_ceiling',
            );
            if (Decimal::compare($insurableIncome, $ceiling) > 0) {
                $insurableIncome = $ceiling;
            }
        }

        $employeeInsurance = $this->currencyPolicy->normalize(
            Decimal::multiply($insurableIncome, $employeeRate),
            $precision,
            $roundingMode,
        );
        $employerInsurance = $this->currencyPolicy->normalize(
            Decimal::multiply($insurableIncome, $employerRate),
            $precision,
            $roundingMode,
        );

        $netTotal = $grossTotal;
        foreach ([$deductionTotal, $taxTotal, $employeeInsurance] as $decrease) {
            if (Decimal::compare($netTotal, $decrease) < 0) {
                throw ValidationException::withMessages([
                    'deductions' => 'مجموع کسورات، مالیات و سهم بیمه کارمند از حقوق ناخالص بیشتر است.',
                ]);
            }
            $netTotal = Decimal::subtract($netTotal, $decrease);
        }

        $grossTotal = $this->currencyPolicy->normalize($grossTotal, $precision, $roundingMode);
        $deductionTotal = $this->currencyPolicy->normalize($deductionTotal, $precision, $roundingMode);
        $netTotal = $this->currencyPolicy->normalize($netTotal, $precision, $roundingMode);

        return [
            'currency' => $currency,
            'gross_total' => $grossTotal,
            'deduction_total' => $deductionTotal,
            'tax_total' => $taxTotal,
            'employee_insurance_total' => $employeeInsurance,
            'employer_insurance_total' => $employerInsurance,
            'net_total' => $netTotal,
            'employer_total_cost' => $this->currencyPolicy->normalize(
                Decimal::add($grossTotal, $employerInsurance),
                $precision,
                $roundingMode,
            ),
            'taxable_income' => $this->currencyPolicy->normalize($taxableIncome, $precision, $roundingMode),
            'insurable_income' => $this->currencyPolicy->normalize($insurableIncome, $precision, $roundingMode),
            'lines' => $lines,
        ];
    }

    /**
     * @return array{component_code: string, description: string, amount: string, is_taxable: bool, is_insurable: bool}
     */
    private function normalizeComponent(mixed $component, int $precision, string $roundingMode, string $field): array
    {
        if (! is_array($component)
            || ! is_string($component['code'] ?? null)
            || preg_match('/^[A-Za-z0-9._-]{1,48}$/', $component['code']) !== 1
            || ! is_string($component['description'] ?? null)
            || trim($component['description']) === ''
            || mb_strlen($component['description']) > 180
            || ! is_bool($component['is_taxable'] ?? null)
            || ! is_bool($component['is_insurable'] ?? null)) {
            throw ValidationException::withMessages([
                $field => 'کد، شرح و وضعیت شمول مالیات و بیمه هر قلم باید معتبر و صریح باشد.',
            ]);
        }

        $amount = $this->normalizeAmount($component['amount'] ?? null, $precision, $roundingMode, $field);
        if (Decimal::compare($amount, '0') < 0) {
            throw ValidationException::withMessages([
                $field => 'مبلغ اقلام حقوقی باید غیرمنفی باشد.',
            ]);
        }

        return [
            'component_code' => strtoupper($component['code']),
            'description' => trim($component['description']),
            'amount' => $amount,
            'is_taxable' => $component['is_taxable'],
            'is_insurable' => $component['is_insurable'],
        ];
    }

    private function normalizeAmount(mixed $value, int $precision, string $roundingMode, string $field): string
    {
        if ((! is_string($value) && ! is_int($value))
            || preg_match('/^(0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', (string) $value) !== 1) {
            throw ValidationException::withMessages([
                $field => 'مبلغ باید عدد غیرمنفی و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        $normalized = $this->currencyPolicy->normalize((string) $value, $precision, $roundingMode);
        if (Decimal::compare($normalized, (string) $value) !== 0) {
            throw ValidationException::withMessages([
                $field => 'مبلغ با دقت ارز انتخاب‌شده سازگار نیست و نباید بی‌صدا گرد شود.',
            ]);
        }

        return $normalized;
    }

    private function normalizeRate(mixed $value, string $field): string
    {
        if ((! is_string($value) && ! is_int($value))
            || preg_match('/^(0|[1-9][0-9]?)(?:\.[0-9]{1,4})?$/', (string) $value) !== 1) {
            throw ValidationException::withMessages([
                $field => 'نرخ بیمه باید عددی بین صفر و یک باشد.',
            ]);
        }

        $rate = $this->currencyPolicy->normalize((string) $value, 4, 'down');
        if (Decimal::compare($rate, '1') > 0) {
            throw ValidationException::withMessages([
                $field => 'نرخ بیمه باید عددی بین صفر و یک باشد.',
            ]);
        }

        return $rate;
    }
}
