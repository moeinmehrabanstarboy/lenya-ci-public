<?php

namespace Tests\Unit\Payroll;

use App\Services\Payroll\CalculatePayrollAmounts;
use App\Services\Payroll\ProgressiveTaxCalculator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PayrollCalculatorTest extends TestCase
{
    public function test_progressive_tax_is_calculated_by_marginal_bands(): void
    {
        $tax = app(ProgressiveTaxCalculator::class)->calculate(
            '4000',
            '1000',
            [
                ['up_to' => '2000', 'rate' => '0.1000'],
                ['up_to' => '3000', 'rate' => '0.2000'],
                ['up_to' => null, 'rate' => '0.3000'],
            ],
            2,
        );

        $this->assertSame('600.0000', $tax);
    }

    public function test_payroll_calculation_uses_explicit_rule_flags_and_exact_amounts(): void
    {
        $result = app(CalculatePayrollAmounts::class)->execute([
            'currency' => 'USD',
            'precision' => 2,
            'base_salary' => '10000.00',
            'earnings' => [
                [
                    'code' => 'ALLOWANCE',
                    'description' => 'Allowance',
                    'amount' => '2000.00',
                    'is_taxable' => true,
                    'is_insurable' => true,
                ],
                [
                    'code' => 'OVERTIME',
                    'description' => 'Overtime',
                    'amount' => '500.00',
                    'is_taxable' => true,
                    'is_insurable' => false,
                ],
            ],
            'deductions' => [
                [
                    'code' => 'ADVANCE',
                    'description' => 'Advance',
                    'amount' => '1000.00',
                    'is_taxable' => false,
                    'is_insurable' => false,
                ],
            ],
            'tax_rules' => [
                'basis' => 'period',
                'exemption' => '10000.00',
                'base_salary_taxable' => true,
                'brackets' => [
                    ['up_to' => '20000.00', 'rate' => '0.1000'],
                    ['up_to' => null, 'rate' => '0.2000'],
                ],
            ],
            'insurance_rules' => [
                'base_salary_insurable' => true,
                'employee_rate' => '0.1000',
                'employer_rate' => '0.2000',
            ],
        ]);

        $this->assertSame('12500.0000', $result['gross_total']);
        $this->assertSame('1000.0000', $result['deduction_total']);
        $this->assertSame('250.0000', $result['tax_total']);
        $this->assertSame('1200.0000', $result['employee_insurance_total']);
        $this->assertSame('2400.0000', $result['employer_insurance_total']);
        $this->assertSame('10050.0000', $result['net_total']);
        $this->assertSame('14900.0000', $result['employer_total_cost']);
        $this->assertSame('12500.0000', $result['taxable_income']);
        $this->assertSame('12000.0000', $result['insurable_income']);
    }

    public function test_year_to_date_tax_subtracts_tax_already_withheld(): void
    {
        $result = app(CalculatePayrollAmounts::class)->execute([
            'currency' => 'USD',
            'precision' => 2,
            'base_salary' => '500.00',
            'taxable_income_ytd' => '4000.00',
            'tax_paid_ytd' => '350.00',
            'tax_rules' => [
                'basis' => 'year_to_date',
                'exemption' => '1000.00',
                'base_salary_taxable' => true,
                'brackets' => [
                    ['up_to' => '2000.00', 'rate' => '0.1000'],
                    ['up_to' => '3000.00', 'rate' => '0.2000'],
                    ['up_to' => null, 'rate' => '0.3000'],
                ],
            ],
            'insurance_rules' => [
                'base_salary_insurable' => false,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        $this->assertSame('250.0000', $result['tax_total']);
        $this->assertSame('0.0000', $result['employee_insurance_total']);
        $this->assertSame('0.0000', $result['employer_insurance_total']);
        $this->assertSame('250.0000', $result['net_total']);
    }

    public function test_payroll_rejects_deductions_that_exceed_gross_pay(): void
    {
        $this->expectException(ValidationException::class);

        app(CalculatePayrollAmounts::class)->execute([
            'currency' => 'USD',
            'precision' => 2,
            'base_salary' => '100.00',
            'deductions' => [
                [
                    'code' => 'ADVANCE',
                    'description' => 'Advance',
                    'amount' => '200.00',
                    'is_taxable' => false,
                    'is_insurable' => false,
                ],
            ],
            'tax_rules' => [
                'basis' => 'period',
                'exemption' => '0',
                'base_salary_taxable' => false,
                'brackets' => [
                    ['up_to' => null, 'rate' => '0'],
                ],
            ],
            'insurance_rules' => [
                'base_salary_insurable' => false,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);
    }

    public function test_tax_brackets_must_end_with_an_unbounded_final_band(): void
    {
        $this->expectException(ValidationException::class);

        app(ProgressiveTaxCalculator::class)->calculate(
            '4000',
            '1000',
            [
                ['up_to' => '3000', 'rate' => '0.1'],
            ],
            2,
        );
    }
}
