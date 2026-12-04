<?php

namespace Tests\Unit\Operations;

use App\Support\Operations\WeightMeasurement;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WeightMeasurementTest extends TestCase
{
    public function test_gross_and_tare_produce_actual_net_quantity(): void
    {
        $result = (new WeightMeasurement())->normalize([
            'weight_method' => 'gross_tare',
            'weight_unit' => 'kg',
            'gross_weight' => '15.5000',
            'tare_weight' => '0.5000',
        ], 'kg', 42);

        $this->assertSame('15.0000', $result['quantity']);
        $this->assertSame('15.5000', $result['gross_weight']);
        $this->assertSame('0.5000', $result['tare_weight']);
        $this->assertSame('15.0000', $result['net_weight']);
        $this->assertSame('kg', $result['weight_unit']);
        $this->assertSame('gross_tare', $result['weight_method']);
        $this->assertSame(42, $result['weight_recorded_by']);
        $this->assertNotNull($result['weight_recorded_at']);
    }

    public function test_gram_measurement_is_converted_to_product_kilograms(): void
    {
        $result = (new WeightMeasurement())->normalize([
            'weight_method' => 'net',
            'weight_unit' => 'g',
            'net_weight' => '15000',
        ], 'kg', 7);

        $this->assertSame('15.0000', $result['quantity']);
        $this->assertSame('15000', $result['net_weight']);
        $this->assertSame('g', $result['weight_unit']);
    }

    public function test_kilogram_measurement_is_converted_to_product_grams(): void
    {
        $result = (new WeightMeasurement())->normalize([
            'weight_method' => 'net',
            'weight_unit' => 'kg',
            'net_weight' => '1.2500',
        ], 'g', 7);

        $this->assertSame('1250.0000', $result['quantity']);
    }

    public function test_non_weighted_line_keeps_entered_quantity(): void
    {
        $result = (new WeightMeasurement())->normalize([
            'quantity' => '3.2500',
        ], 'piece', 7);

        $this->assertSame('3.2500', $result['quantity']);
        $this->assertNull($result['net_weight']);
        $this->assertNull($result['weight_recorded_by']);
    }

    #[DataProvider('invalidWeightCases')]
    public function test_invalid_measurement_is_rejected(array $data, string $unit): void
    {
        $this->expectException(ValidationException::class);

        (new WeightMeasurement())->normalize($data, $unit, 7);
    }

    public static function invalidWeightCases(): array
    {
        return [
            'zero net weight' => [[
                'weight_method' => 'net', 'weight_unit' => 'kg', 'net_weight' => '0',
            ], 'kg'],
            'negative net weight' => [[
                'weight_method' => 'net', 'weight_unit' => 'kg', 'net_weight' => '-1',
            ], 'kg'],
            'tare greater than gross' => [[
                'weight_method' => 'gross_tare', 'weight_unit' => 'kg', 'gross_weight' => '1', 'tare_weight' => '2',
            ], 'kg'],
            'zero gross weight' => [[
                'weight_method' => 'gross_tare', 'weight_unit' => 'kg', 'gross_weight' => '0', 'tare_weight' => '0',
            ], 'kg'],
            'unsupported unit conversion' => [[
                'weight_method' => 'net', 'weight_unit' => 'lb', 'net_weight' => '5',
            ], 'kg'],
            'missing unit' => [[
                'weight_method' => 'net', 'net_weight' => '5',
            ], 'kg'],
        ];
    }
}
