<?php

namespace Tests\Unit\Financial;

use App\Support\Financial\CurrencyPolicy;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CurrencyPolicyTest extends TestCase
{
    #[DataProvider('roundingCases')]
    public function test_it_normalizes_amounts_with_the_selected_currency_precision_and_mode(
        string $amount,
        int $precision,
        string $mode,
        string $expected,
    ): void {
        $this->assertSame($expected, (new CurrencyPolicy())->normalize($amount, $precision, $mode));
    }

    public static function roundingCases(): array
    {
        return [
            'zero decimal half up' => ['12.5000', 0, 'half_up', '13.0000'],
            'two decimal half up' => ['12.3450', 2, 'half_up', '12.3500'],
            'two decimal half even down' => ['12.3450', 2, 'half_even', '12.3400'],
            'two decimal half even up' => ['12.3550', 2, 'half_even', '12.3600'],
            'down truncates positive' => ['12.3499', 2, 'down', '12.3400'],
            'up rounds positive away from zero' => ['12.3401', 2, 'up', '12.3500'],
            'negative half up' => ['-12.3450', 2, 'half_up', '-12.3500'],
            'negative up is away from zero' => ['-12.3401', 2, 'up', '-12.3500'],
            'negative down is toward zero' => ['-12.3499', 2, 'down', '-12.3400'],
            'zero normalizes negative zero' => ['-0.0001', 2, 'down', '0.0000'],
        ];
    }

    public function test_it_uses_currency_minor_unit_defaults(): void
    {
        $policy = new CurrencyPolicy();

        $this->assertSame(0, $policy->precision('IRR'));
        $this->assertSame(0, $policy->precision('JPY'));
        $this->assertSame(3, $policy->precision('KWD'));
        $this->assertSame(4, $policy->precision('CLF'));
        $this->assertSame(4, $policy->precision('UYW'));
        $this->assertSame(2, $policy->precision('EUR'));
        $this->assertSame(4, $policy->precision('EUR', 4));
    }

    public function test_it_rejects_invalid_precision_and_rounding_mode(): void
    {
        $this->expectException(ValidationException::class);
        (new CurrencyPolicy())->normalize('10.00', 5, 'half_up');
    }

    public function test_it_rejects_non_decimal_input(): void
    {
        $this->expectException(ValidationException::class);
        (new CurrencyPolicy())->normalize('1e3', 2, 'half_up');
    }
}
