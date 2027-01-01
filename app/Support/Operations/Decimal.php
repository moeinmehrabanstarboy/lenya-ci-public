<?php

namespace App\Support\Operations;

use InvalidArgumentException;

final class Decimal
{
    /** @return array{int, string} */
    private static function scaled(string|int|float $value): array
    {
        $raw = trim((string) $value);
        if (! preg_match('/^(-?)(0|[1-9][0-9]{0,15})(?:\.([0-9]{1,4}))?$/', $raw, $matches)) {
            throw new InvalidArgumentException('Invalid decimal precision or range.');
        }

        $digits = ltrim($matches[2].str_pad($matches[3] ?? '', 4, '0'), '0') ?: '0';
        $sign = $matches[1] === '-' && $digits !== '0' ? -1 : 1;

        return [$sign, $digits];
    }

    private static function compareDigits(string $a, string $b): int
    {
        $a = ltrim($a, '0') ?: '0';
        $b = ltrim($b, '0') ?: '0';

        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }

    private static function addDigits(string $a, string $b): string
    {
        $i = strlen($a) - 1;
        $j = strlen($b) - 1;
        $carry = 0;
        $out = '';

        while ($i >= 0 || $j >= 0 || $carry) {
            $sum = ($i >= 0 ? (int) $a[$i--] : 0) + ($j >= 0 ? (int) $b[$j--] : 0) + $carry;
            $out = ($sum % 10).$out;
            $carry = intdiv($sum, 10);
        }

        return ltrim($out, '0') ?: '0';
    }

    private static function subtractDigits(string $a, string $b): string
    {
        $i = strlen($a) - 1;
        $j = strlen($b) - 1;
        $borrow = 0;
        $out = '';

        while ($i >= 0) {
            $digit = (int) $a[$i--] - $borrow - ($j >= 0 ? (int) $b[$j--] : 0);
            $borrow = $digit < 0 ? 1 : 0;
            if ($borrow) {
                $digit += 10;
            }
            $out = $digit.$out;
        }

        return ltrim($out, '0') ?: '0';
    }

    private static function formatScaled(string $digits, int $sign = 1): string
    {
        $digits = ltrim($digits, '0') ?: '0';
        if (strlen($digits) > 20) {
            throw new InvalidArgumentException('Decimal exceeds DECIMAL(20,4) range.');
        }

        $digits = str_pad($digits, 5, '0', STR_PAD_LEFT);
        $formatted = substr($digits, 0, -4).'.'.substr($digits, -4);

        return $sign < 0 && $digits !== '00000' ? '-'.$formatted : $formatted;
    }

    private static function addSigned(int $leftSign, string $left, int $rightSign, string $right): string
    {
        if ($leftSign === $rightSign) {
            return self::formatScaled(self::addDigits($left, $right), $leftSign);
        }

        $comparison = self::compareDigits($left, $right);
        if ($comparison === 0) {
            return self::formatScaled('0');
        }

        return $comparison > 0
            ? self::formatScaled(self::subtractDigits($left, $right), $leftSign)
            : self::formatScaled(self::subtractDigits($right, $left), $rightSign);
    }

    public static function compare(string|int|float $a, string|int|float $b): int
    {
        [$leftSign, $left] = self::scaled($a);
        [$rightSign, $right] = self::scaled($b);

        if ($leftSign !== $rightSign) {
            return $leftSign <=> $rightSign;
        }

        return self::compareDigits($left, $right) * $leftSign;
    }

    public static function add(string|int|float $a, string|int|float $b): string
    {
        [$leftSign, $left] = self::scaled($a);
        [$rightSign, $right] = self::scaled($b);

        return self::addSigned($leftSign, $left, $rightSign, $right);
    }

    public static function subtract(string|int|float $a, string|int|float $b): string
    {
        $result = self::subtractSigned($a, $b);

        if (str_starts_with($result, '-')) {
            throw new InvalidArgumentException('Negative decimal result.');
        }

        return $result;
    }

    /**
     * Return an exact signed decimal difference without converting through float.
     * Use this for net balances, valuation variances and reconciliation deltas
     * where a legitimate negative result must be retained.
     */
    public static function subtractSigned(string|int|float $a, string|int|float $b): string
    {
        [$leftSign, $left] = self::scaled($a);
        [$rightSign, $right] = self::scaled($b);

        return self::addSigned($leftSign, $left, -$rightSign, $right);
    }

    /**
     * Divide a decimal by a positive whole number, rounding half-up to 4 places.
     * This is used for minute-to-hour payroll conversions without floating point.
     */
    public static function divideByInteger(string|int|float $value, int $divisor): string
    {
        if ($divisor < 1 || $divisor > 1_000_000) {
            throw new InvalidArgumentException('Decimal divisor must be a positive bounded integer.');
        }

        [$sign, $digits] = self::scaled($value);
        $quotient = '';
        $remainder = 0;

        foreach (str_split($digits) as $digit) {
            $current = ($remainder * 10) + (int) $digit;
            $quotient .= (string) intdiv($current, $divisor);
            $remainder = $current % $divisor;
        }

        $quotient = ltrim($quotient, '0') ?: '0';
        if (($remainder * 2) >= $divisor) {
            $quotient = self::addDigits($quotient, '1');
        }

        return self::formatScaled($quotient, $sign);
    }

    private static function multiplyDigits(string $leftValue, string $rightValue): string
    {
        $left = str_split($leftValue);
        $right = str_split($rightValue);
        $digits = array_fill(0, count($left) + count($right), 0);

        for ($i = count($left) - 1; $i >= 0; $i--) {
            for ($j = count($right) - 1; $j >= 0; $j--) {
                $digits[$i + $j + 1] += (int) $left[$i] * (int) $right[$j];
            }
        }

        for ($i = count($digits) - 1; $i > 0; $i--) {
            $digits[$i - 1] += intdiv($digits[$i], 10);
            $digits[$i] %= 10;
        }

        return ltrim(implode('', $digits), '0') ?: '0';
    }

    private static function multiplySmallDigits(string $value, int $factor): string
    {
        if ($factor < 0 || $factor > 9) {
            throw new InvalidArgumentException('Invalid small multiplier.');
        }
        $carry = 0;
        $output = '';
        for ($index = strlen($value) - 1; $index >= 0; $index--) {
            $product = ((int) $value[$index] * $factor) + $carry;
            $output = (string) ($product % 10).$output;
            $carry = intdiv($product, 10);
        }
        while ($carry > 0) {
            $output = (string) ($carry % 10).$output;
            $carry = intdiv($carry, 10);
        }

        return ltrim($output, '0') ?: '0';
    }

    /** @return array{string, string} Quotient and remainder. */
    private static function divideDigits(string $numerator, string $denominator): array
    {
        if ($denominator === '0') {
            throw new InvalidArgumentException('Division by zero.');
        }
        $quotient = '';
        $remainder = '0';
        foreach (str_split($numerator) as $digit) {
            $remainder = ltrim(($remainder === '0' ? '' : $remainder).$digit, '0') ?: '0';
            $quotientDigit = 0;
            while (self::compareDigits($remainder, $denominator) >= 0) {
                $remainder = self::subtractDigits($remainder, $denominator);
                $quotientDigit++;
            }
            $quotient .= (string) $quotientDigit;
        }

        return [ltrim($quotient, '0') ?: '0', $remainder];
    }

    /**
     * Divide exact 4-decimal inputs while retaining a caller-selected result scale.
     * Used for conversion factors, which may be smaller than the stock quantity precision.
     */
    public static function divideToPrecision(
        string|int|float $a,
        string|int|float $b,
        int $precision = 10,
    ): string {
        if ($precision < 0 || $precision > 10) {
            throw new InvalidArgumentException('Requested decimal precision is outside the supported range.');
        }

        [$leftSign, $left] = self::scaled($a);
        [$rightSign, $right] = self::scaled($b);
        if ($right === '0') {
            throw new InvalidArgumentException('Division by zero.');
        }

        [$quotient, $remainder] = self::divideDigits($left.str_repeat('0', $precision), $right);
        if (self::compareDigits(self::multiplySmallDigits($remainder, 2), $right) >= 0) {
            $quotient = self::addDigits($quotient, '1');
        }

        $quotient = str_pad($quotient, $precision + 1, '0', STR_PAD_LEFT);
        $integer = $precision === 0 ? $quotient : substr($quotient, 0, -$precision);
        $fraction = $precision === 0 ? '' : '.'.substr($quotient, -$precision);
        if (strlen(ltrim($integer, '0') ?: '0') > (20 - $precision)) {
            throw new InvalidArgumentException('Decimal conversion factor exceeds its storage range.');
        }

        return ($leftSign * $rightSign < 0 && trim($quotient, '0') !== '' ? '-' : '')
            .(ltrim($integer, '0') ?: '0')
            .$fraction;
    }

    /**
     * Calculate value × numerator ÷ denominator with one final 4-place rounding.
     * This avoids losing small ratios by rounding an intermediate conversion factor.
     */
    public static function multiplyDivide(
        string|int|float $value,
        string|int|float $numerator,
        string|int|float $denominator,
    ): string {
        [$valueSign, $valueDigits] = self::scaled($value);
        [$numeratorSign, $numeratorDigits] = self::scaled($numerator);
        [$denominatorSign, $denominatorDigits] = self::scaled($denominator);

        if ($denominatorDigits === '0') {
            throw new InvalidArgumentException('Division by zero.');
        }

        $product = self::multiplyDigits($valueDigits, $numeratorDigits);
        [$quotient, $remainder] = self::divideDigits($product, $denominatorDigits);

        if (self::compareDigits(self::multiplySmallDigits($remainder, 2), $denominatorDigits) >= 0) {
            $quotient = self::addDigits($quotient, '1');
        }

        return self::formatScaled($quotient, $valueSign * $numeratorSign * $denominatorSign);
    }

    public static function divide(string|int|float $a, string|int|float $b): string
    {
        [$leftSign, $left] = self::scaled($a);
        [$rightSign, $right] = self::scaled($b);
        if ($right === '0') {
            throw new InvalidArgumentException('Division by zero.');
        }
        [$quotient, $remainder] = self::divideDigits($left.'0000', $right);
        if (self::compareDigits(self::multiplySmallDigits($remainder, 2), $right) >= 0) {
            $quotient = self::addDigits($quotient, '1');
        }

        return self::formatScaled($quotient, $leftSign * $rightSign);
    }

    /**
     * Divide two exact decimals and round the result to the nearest whole
     * integer using half-up rounding, without first truncating to 4 places.
     */
    public static function divideRoundHalfUpToInteger(string|int|float $a, string|int|float $b): string
    {
        [$leftSign, $left] = self::scaled($a);
        [$rightSign, $right] = self::scaled($b);

        if ($right === '0') {
            throw new InvalidArgumentException('Division by zero.');
        }

        [$quotient, $remainder] = self::divideDigits($left, $right);
        if (self::compareDigits(self::multiplySmallDigits($remainder, 2), $right) >= 0) {
            $quotient = self::addDigits($quotient, '1');
        }

        $sign = $leftSign * $rightSign;

        return $sign < 0 && $quotient !== '0' ? '-'.$quotient : $quotient;
    }

    public static function multiply(string|int|float $a, string|int|float $b): string
    {
        [$leftSign, $leftValue] = self::scaled($a);
        [$rightSign, $rightValue] = self::scaled($b);
        $product = self::multiplyDigits($leftValue, $rightValue);
        if (strlen($product) <= 4) {
            $rounded = self::compareDigits($product, '5000') >= 0 ? '1' : '0';

            return self::formatScaled($rounded, $leftSign * $rightSign);
        }

        $scaled = substr($product, 0, -4);
        if ((int) $product[strlen($product) - 4] >= 5) {
            $scaled = self::addDigits($scaled, '1');
        }

        return self::formatScaled($scaled, $leftSign * $rightSign);
    }
}
