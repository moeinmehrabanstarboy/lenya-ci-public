<?php

namespace App\Services\Payroll;

use App\Support\Operations\Decimal;
use Illuminate\Validation\ValidationException;

final class PayrollRuleSetRules
{
    public const TYPES = ['income_tax', 'social_insurance'];

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    public function validate(string $type, array $rules): array
    {
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages([
                'rule_type' => 'نوع مجموعه قواعد حقوق و دستمزد پشتیبانی نمی‌شود.',
            ]);
        }

        return match ($type) {
            'income_tax' => $this->validateIncomeTax($rules),
            'social_insurance' => $this->validateSocialInsurance($rules),
        };
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validateIncomeTax(array $rules): array
    {
        if (! in_array($rules['basis'] ?? null, ['period', 'year_to_date'], true)
            || ! is_bool($rules['base_salary_taxable'] ?? null)
            || ! $this->isAmount($rules['exemption'] ?? null)
            || ! is_array($rules['brackets'] ?? null)
            || ! array_is_list($rules['brackets'])
            || count($rules['brackets']) < 1
            || count($rules['brackets']) > 30) {
            throw ValidationException::withMessages([
                'rules' => 'ساختار قواعد مالیات حقوق کامل یا معتبر نیست.',
            ]);
        }

        $previousLimit = (string) $rules['exemption'];
        $lastIndex = count($rules['brackets']) - 1;

        foreach ($rules['brackets'] as $index => $bracket) {
            if (! is_array($bracket)
                || ! $this->isRate($bracket['rate'] ?? null)) {
                throw ValidationException::withMessages([
                    'rules.brackets' => 'نرخ هر پله مالیاتی باید بین صفر و یک و حداکثر چهار رقم اعشار باشد.',
                ]);
            }

            $upperLimit = $bracket['up_to'] ?? null;
            if ($upperLimit === null) {
                if ($index !== $lastIndex) {
                    throw ValidationException::withMessages([
                        'rules.brackets' => 'فقط آخرین پله مالیاتی می‌تواند سقف نامحدود داشته باشد.',
                    ]);
                }

                continue;
            }

            if (! $this->isAmount($upperLimit)
                || Decimal::compare((string) $upperLimit, $previousLimit) <= 0) {
                throw ValidationException::withMessages([
                    'rules.brackets' => 'سقف پله‌های مالیاتی باید صعودی و بزرگ‌تر از معافیت باشد.',
                ]);
            }

            $previousLimit = (string) $upperLimit;
        }

        if (($rules['brackets'][$lastIndex]['up_to'] ?? null) !== null) {
            throw ValidationException::withMessages([
                'rules.brackets' => 'آخرین پله مالیاتی باید بدون سقف باشد.',
            ]);
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validateSocialInsurance(array $rules): array
    {
        if (! is_bool($rules['base_salary_insurable'] ?? null)
            || ! $this->isRate($rules['employee_rate'] ?? null)
            || ! $this->isRate($rules['employer_rate'] ?? null)
            || (array_key_exists('insurable_ceiling', $rules)
                && $rules['insurable_ceiling'] !== null
                && ! $this->isAmount($rules['insurable_ceiling']))) {
            throw ValidationException::withMessages([
                'rules' => 'ساختار قواعد سهم بیمه کارمند و کارفرما معتبر نیست.',
            ]);
        }

        return $rules;
    }

    private function isAmount(mixed $value): bool
    {
        return (is_string($value) || is_int($value))
            && preg_match('/^(0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', (string) $value) === 1;
    }

    private function isRate(mixed $value): bool
    {
        if ((! is_string($value) && ! is_int($value))
            || preg_match('/^(0|[1-9][0-9]?)(?:\.[0-9]{1,4})?$/', (string) $value) !== 1) {
            return false;
        }

        return Decimal::compare((string) $value, '1') <= 0;
    }
}
