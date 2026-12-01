<?php

namespace App\\Support\\Financial;

use InvalidArgumentException;

final class DecimalAmount
{
    /**
     * Normalize a DECIMAL(20, 4) database value without floating-point math.
     */
    public static function format(string|int|float|null $value): string
    {
        $raw = trim((string) ($value ?? '0'));

        if (! preg_match('/^(-?)(0|[1-9][0-9]{0,15})(?:\\.([0-9]{1,4}))?$/', $raw, $matches)) {
            throw new InvalidArgumentException('Invalid DECIMAL(20, 4) value.');
        }

        $fraction = str_pad($matches[3] ?? '', 4, '0');
        $isZero = $matches[2] === '0' && $fraction === '0000';

        return ($matches[1] === '-' && ! $isZero ? '-' : '')
            .$matches[2].'.'.$fraction;
    }
}
