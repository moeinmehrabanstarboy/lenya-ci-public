<?php

namespace Tests\Unit\Operations;

use App\Support\Operations\Decimal;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DecimalTest extends TestCase
{
    #[DataProvider('additionCases')]
    public function test_addition_is_exact(string $left, string $right, string $expected): void
    {
        if ($expected === 'overflow') {
            $this->expectException(InvalidArgumentException::class);
            Decimal::add($left, $right);

            return;
        }
        $this->assertSame($expected, Decimal::add($left, $right));
    }

    public static function additionCases(): array
    {
        return [
            ['0.1', '0.2', '0.3000'],
            ['9999999999999999.9999', '0.0001', 'overflow'],
            ['12.3456', '0.6544', '13.0000'],
        ];
    }

    public function test_subtraction_and_comparison_preserve_four_decimal_places(): void
    {
        $this->assertSame('0.0001', Decimal::subtract('1.0000', '0.9999'));
        $this->assertSame(0, Decimal::compare('2.5', '2.5000'));
        $this->assertSame(-1, Decimal::compare('0.9999', '1'));
    }

    public function test_multiplication_rounds_to_four_decimal_places(): void
    {
        $this->assertSame('0.0500', Decimal::multiply('0.1', '0.5'));
        $this->assertSame('2.4690', Decimal::multiply('1.2345', '2'));
        $this->assertSame('0.0001', Decimal::multiply('0.0001', '1'));
        $this->assertSame('0.0001', Decimal::multiply('0.0003', '0.3'));
        $this->assertSame('0.0000', Decimal::multiply('0.0001', '0.4'));
    }

    public function test_signed_subtraction_preserves_negative_financial_differences(): void
    {
        $this->assertSame('-1.0000', Decimal::subtractSigned('12.0000', '13.0000'));
        $this->assertSame('1.0000', Decimal::subtractSigned('13.0000', '12.0000'));
        $this->assertSame('0.0000', Decimal::subtractSigned('12.0000', '12.0000'));

        $this->expectException(InvalidArgumentException::class);
        Decimal::subtract('12.0000', '13.0000');
    }

    public function test_signed_addition_supports_inventory_deltas(): void
    {
        $this->assertSame('8.0000', Decimal::add('10', '-2'));
        $this->assertSame('-2.0000', Decimal::add('0', '-2'));
        $this->assertSame(1, Decimal::compare('-1', '-2'));
        $this->assertSame(-1, Decimal::compare('-1', '0'));
    }

    public function test_division_rounds_half_up_to_whole_integer_without_float_arithmetic(): void
    {
        $this->assertSame('1', Decimal::divideRoundHalfUpToInteger('1.4999', '1'));
        $this->assertSame('2', Decimal::divideRoundHalfUpToInteger('1.5000', '1'));
        $this->assertSame('2', Decimal::divideRoundHalfUpToInteger('1.5001', '1'));
        $this->assertSame('-1', Decimal::divideRoundHalfUpToInteger('-1.4999', '1'));
        $this->assertSame('-2', Decimal::divideRoundHalfUpToInteger('-1.5000', '1'));
        $this->assertSame('-2', Decimal::divideRoundHalfUpToInteger('-1.5001', '1'));
        $this->assertSame('-2', Decimal::divideRoundHalfUpToInteger('1.5000', '-1'));
        $this->assertSame('0', Decimal::divideRoundHalfUpToInteger('0.5000', '2'));
    }

    public function test_invalid_precision_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Decimal::add('1.00000', '2');
    }
}
