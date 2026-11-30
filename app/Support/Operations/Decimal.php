<?php

namespace App\Support\Operations;

use InvalidArgumentException;

final class Decimal
{
    private static function scaled(string|int|float $value): string
    {
        $raw = trim((string) $value);
        if (! preg_match('/^(0|[1-9][0-9]{0,15})(?:\.([0-9]{1,4}))?$/', $raw, $matches)) {
            throw new InvalidArgumentException('Invalid decimal precision or range.');
        }
        return ltrim($matches[1].str_pad($matches[2] ?? '', 4, '0'), '0') ?: '0';
    }

    private static function compareDigits(string $a, string $b): int
    {
        $a = ltrim($a, '0') ?: '0'; $b = ltrim($b, '0') ?: '0';
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }

    private static function addDigits(string $a, string $b): string
    {
        $i = strlen($a) - 1; $j = strlen($b) - 1; $carry = 0; $out = '';
        while ($i >= 0 || $j >= 0 || $carry) {
            $sum = ($i >= 0 ? (int) $a[$i--] : 0) + ($j >= 0 ? (int) $b[$j--] : 0) + $carry;
            $out = ($sum % 10).$out; $carry = intdiv($sum, 10);
        }
        return ltrim($out, '0') ?: '0';
    }

    private static function subtractDigits(string $a, string $b): string
    {
        $i = strlen($a) - 1; $j = strlen($b) - 1; $borrow = 0; $out = '';
        while ($i >= 0) {
            $digit = (int) $a[$i--] - $borrow - ($j >= 0 ? (int) $b[$j--] : 0);
            $borrow = $digit < 0 ? 1 : 0;
            if ($borrow) $digit += 10;
            $out = $digit.$out;
        }
        return ltrim($out, '0') ?: '0';
    }

    private static function formatScaled(string $digits): string
    {
        $digits = ltrim($digits, '0') ?: '0';
        if (strlen($digits) > 20) throw new InvalidArgumentException('Decimal exceeds DECIMAL(20,4) range.');
        $digits = str_pad($digits, 5, '0', STR_PAD_LEFT);
        return substr($digits, 0, -4).'.'.substr($digits, -4);
    }

    public static function compare(string|int|float $a, string|int|float $b): int
    {
        return self::compareDigits(self::scaled($a), self::scaled($b));
    }

    public static function add(string|int|float $a, string|int|float $b): string
    {
        return self::formatScaled(self::addDigits(self::scaled($a), self::scaled($b)));
    }

    public static function subtract(string|int|float $a, string|int|float $b): string
    {
        $left = self::scaled($a); $right = self::scaled($b);
        if (self::compareDigits($left, $right) < 0) throw new InvalidArgumentException('Negative decimal result.');
        return self::formatScaled(self::subtractDigits($left, $right));
    }

    public static function multiply(string|int|float $a, string|int|float $b): string
    {
        $left = str_split(self::scaled($a)); $right = str_split(self::scaled($b));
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
        $product = ltrim(implode('', $digits), '0') ?: '0';
        if (strlen($product) <= 4) return self::formatScaled(self::compareDigits($product, '5000') >= 0 ? '1' : '0');
        $scaled = substr($product, 0, -4);
        if ((int) $product[strlen($product) - 4] >= 5) $scaled = self::addDigits($scaled, '1');
        return self::formatScaled($scaled);
    }
}
