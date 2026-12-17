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

    public function test_counting_hand_is_deliberately_unmapped_until_product_factor_is_defined(): void
    {
        $units = collect(MeasurementUnitCatalog::defaults())->keyBy('code');
        $this->assertNull($units['SYS-COUNT-HAND']['factor_to_base']);
    }

    public function test_defaults_cover_all_requested_unit_categories(): void
    {
        $this->assertSame(['mass', 'count', 'packaging', 'volume', 'length', 'area'], collect(MeasurementUnitCatalog::defaults())->pluck('category')->unique()->all());
    }
}
