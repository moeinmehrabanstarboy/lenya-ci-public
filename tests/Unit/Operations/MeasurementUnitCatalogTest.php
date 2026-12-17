<?php

namespace Tests\Unit\Operations;

use App\Support\Operations\MeasurementUnitCatalog;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class MeasurementUnitCatalogTest extends TestCase
{
    public function test_metric_mass_volume_length_and_area_factors_are_consistent(): void
    {
        $units = collect(MeasurementUnitCatalog::defaults())->keyBy('code');

        $this->assertSame('1000.0000', MeasurementUnitCatalog::convert('1', (object) $units['SYS-MASS-KG'], (object) $units['SYS-MASS-G']));
        $this->assertSame('1000.0000', MeasurementUnitCatalog::convert('1', (object) $units['SYS-VOLUME-L'], (object) $units['SYS-VOLUME-ML']));
        $this->assertSame('100.0000', MeasurementUnitCatalog::convert('1', (object) $units['SYS-LENGTH-M'], (object) $units['SYS-LENGTH-CM']));
        $this->assertSame('10000.0000', MeasurementUnitCatalog::convert('1', (object) $units['SYS-AREA-M2'], (object) $units['SYS-AREA-CM2']));
    }

    public function test_small_standard_conversion_factor_keeps_precision_without_float_arithmetic(): void
    {
        $units = collect(MeasurementUnitCatalog::defaults())->keyBy('code');

        $this->assertSame(
            '0.0000010000',
            \App\Support\Operations\Decimal::divideToPrecision(
                $units['SYS-MASS-MG']['factor_to_base'],
                $units['SYS-MASS-KG']['factor_to_base'],
                10,
            ),
        );
        $this->assertSame('0.0010', MeasurementUnitCatalog::convert(
            '1000',
            (object) $units['SYS-MASS-MG'],
            (object) $units['SYS-MASS-KG'],
        ));
    }

    public function test_multiply_divide_preserves_small_intermediate_ratios(): void
    {
        $this->assertSame(
            '0.0010',
            \\App\\Support\\Operations\\Decimal::multiplyDivide('1000', '0.001', '1000'),
        );
        $this->assertSame(
            '0.0003',
            \\App\\Support\\Operations\\Decimal::multiplyDivide('250', '0.001', '1000'),
        );
        $this->assertSame(
            '1000000.0000',
            \\App\\Support\\Operations\\Decimal::multiplyDivide('1000', '1000', '1'),
        );
    }

    public function test_cross_dimension_conversions_are_rejected(): void
    {
        $units = collect(MeasurementUnitCatalog::defaults())->keyBy('code');

        $this->expectException(ValidationException::class);
        MeasurementUnitCatalog::convert('1', (object) $units['SYS-MASS-KG'], (object) $units['SYS-VOLUME-L']);
    }

    public function test_packaging_units_have_no_implicit_factor(): void
    {
        $units = collect(MeasurementUnitCatalog::defaults())->keyBy('code');

        $this->expectException(ValidationException::class);
        MeasurementUnitCatalog::convert('1', (object) $units['SYS-PACK-CARTON'], (object) $units['SYS-COUNT-EACH']);
    }

    public function test_hand_is_not_assigned_an_assumed_counting_ratio(): void
    {
        $units = collect(MeasurementUnitCatalog::defaults())->keyBy('code');
        $this->assertNull($units['SYS-COUNT-HAND']['factor_to_base']);
    }

    public function test_legacy_abbreviations_resolve_to_canonical_unit_names(): void
    {
        $this->assertSame('کیلوگرم', MeasurementUnitCatalog::canonicalNameForLegacyName('kg'));
        $this->assertSame('گرم', MeasurementUnitCatalog::canonicalNameForLegacyName('G'));
        $this->assertSame('عدد', MeasurementUnitCatalog::canonicalNameForLegacyName('pcs'));
        $this->assertSame('کارتن', MeasurementUnitCatalog::canonicalNameForLegacyName('carton'));
        $this->assertNull(MeasurementUnitCatalog::canonicalNameForLegacyName('crate-custom'));
    }

    public function test_default_catalog_covers_all_requested_categories(): void
    {
        $this->assertSame(
            ['mass', 'count', 'packaging', 'volume', 'length', 'area'],
            collect(MeasurementUnitCatalog::defaults())->pluck('category')->unique()->all(),
        );
    }
}
