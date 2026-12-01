<?php

namespace Tests\\Unit\\Financial;

use App\\Support\\Financial\\DecimalAmount;
use InvalidArgumentException;
use PHPUnit\\Framework\\Attributes\\DataProvider;
use PHPUnit\\Framework\\TestCase;

class DecimalAmountTest extends TestCase
{
    #[DataProvider('validAmounts')]
    public function test_it_formats_database_decimal_values_without_float_rounding(
        string|int|float|null $value,
        string $expected,
    ): void {
        $this->assertSame($expected, DecimalAmount::format($value));
    }

    public static function validAmounts(): array
    {
        return [
            'null becomes zero' => [null, '0.0000'],
            'integer' => [125, '125.0000'],
            'sqlite numeric string' => ['125.5', '125.5000'],
            'mysql decimal string' => ['125.5000', '125.5000'],
            'negative balance' => ['-0.125', '-0.1250'],
            'negative zero is normalized' => ['-0.0000', '0.0000'],
            'maximum integer precision' => ['9999999999999999.9999', '9999999999999999.9999'],
        ];
    }

    public function test_it_rejects_values_outside_the_database_decimal_contract(): void
    {
        foreach (['1.00001', '01.0000', '1e3', '10000000000000000.0000'] as $value) {
            try {
                DecimalAmount::format($value);
                $this->fail("Expected {$value} to be rejected.");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }
}
