<?php

namespace App\Support\Operations;

use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class MeasurementUnitCatalog
{
    /** @return array<int, array<string, string|null>> */
    public static function defaults(): array
    {
        return [
            ['code' => 'SYS-MASS-MG', 'name' => 'میلی‌گرم', 'category' => 'mass', 'dimension' => 'mass', 'symbol' => 'mg', 'ucum_code' => 'mg', 'factor_to_base' => '0.0010', 'description' => 'جرم؛ واحد پایه این بُعد گرم است.'],
            ['code' => 'SYS-MASS-G', 'name' => 'گرم', 'category' => 'mass', 'dimension' => 'mass', 'symbol' => 'g', 'ucum_code' => 'g', 'factor_to_base' => '1.0000', 'description' => 'واحد پایه جرم.'],
            ['code' => 'SYS-MASS-KG', 'name' => 'کیلوگرم', 'category' => 'mass', 'dimension' => 'mass', 'symbol' => 'kg', 'ucum_code' => 'kg', 'factor_to_base' => '1000.0000', 'description' => 'هر کیلوگرم برابر ۱۰۰۰ گرم است.'],
            ['code' => 'SYS-MASS-T', 'name' => 'تن متریک', 'category' => 'mass', 'dimension' => 'mass', 'symbol' => 't', 'ucum_code' => 't', 'factor_to_base' => '1000000.0000', 'description' => 'هر تن متریک برابر ۱۰۰۰ کیلوگرم است.'],

            ['code' => 'SYS-COUNT-EACH', 'name' => 'عدد', 'category' => 'count', 'dimension' => 'count', 'symbol' => 'عدد', 'ucum_code' => null, 'factor_to_base' => '1.0000', 'description' => 'واحد پایه شمارش.'],
            ['code' => 'SYS-COUNT-GRAIN', 'name' => 'دانه', 'category' => 'count', 'dimension' => 'count', 'symbol' => 'دانه', 'ucum_code' => null, 'factor_to_base' => '1.0000', 'description' => 'هر دانه یک واحد شمارش است.'],
            ['code' => 'SYS-COUNT-PAIR', 'name' => 'جفت', 'category' => 'count', 'dimension' => 'count', 'symbol' => 'جفت', 'ucum_code' => null, 'factor_to_base' => '2.0000', 'description' => 'هر جفت برابر دو عدد است.'],
            ['code' => 'SYS-COUNT-HAND', 'name' => 'دست', 'category' => 'count', 'dimension' => 'count', 'symbol' => 'دست', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'معنای شمارشی آن به نوع کالا وابسته است؛ ضریب عمومی ندارد.'],
            ['code' => 'SYS-COUNT-DOZEN', 'name' => 'دوجین', 'category' => 'count', 'dimension' => 'count', 'symbol' => 'دوجین', 'ucum_code' => null, 'factor_to_base' => '12.0000', 'description' => 'هر دوجین برابر ۱۲ عدد است.'],

            ['code' => 'SYS-PACK-PACK', 'name' => 'بسته', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'بسته', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],
            ['code' => 'SYS-PACK-BOX', 'name' => 'جعبه', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'جعبه', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],
            ['code' => 'SYS-PACK-CARTON', 'name' => 'کارتن', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'کارتن', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],
            ['code' => 'SYS-PACK-ENVELOPE', 'name' => 'پاکت', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'پاکت', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],
            ['code' => 'SYS-PACK-BAG', 'name' => 'کیسه', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'کیسه', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],
            ['code' => 'SYS-PACK-BOTTLE', 'name' => 'بطری', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'بطری', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],
            ['code' => 'SYS-PACK-CAN', 'name' => 'قوطی', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'قوطی', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],
            ['code' => 'SYS-PACK-CONTAINER', 'name' => 'ظرف', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'ظرف', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],
            ['code' => 'SYS-PACK-ROLL', 'name' => 'رول', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'رول', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],
            ['code' => 'SYS-PACK-BUNDLE', 'name' => 'بندیل', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'بندیل', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],
            ['code' => 'SYS-PACK-PALLET', 'name' => 'پالت', 'category' => 'packaging', 'dimension' => 'packaging', 'symbol' => 'پالت', 'ucum_code' => null, 'factor_to_base' => null, 'description' => 'بدون ضریب اختصاصی محصول قابل تبدیل نیست.'],

            ['code' => 'SYS-VOLUME-ML', 'name' => 'میلی‌لیتر', 'category' => 'volume', 'dimension' => 'volume', 'symbol' => 'mL', 'ucum_code' => 'mL', 'factor_to_base' => '1.0000', 'description' => 'واحد پایه حجم.'],
            ['code' => 'SYS-VOLUME-L', 'name' => 'لیتر', 'category' => 'volume', 'dimension' => 'volume', 'symbol' => 'L', 'ucum_code' => 'L', 'factor_to_base' => '1000.0000', 'description' => 'هر لیتر برابر ۱۰۰۰ میلی‌لیتر است.'],
            ['code' => 'SYS-VOLUME-M3', 'name' => 'متر مکعب', 'category' => 'volume', 'dimension' => 'volume', 'symbol' => 'm³', 'ucum_code' => 'm3', 'factor_to_base' => '1000000.0000', 'description' => 'هر متر مکعب برابر ۱۰۰۰ لیتر است.'],

            ['code' => 'SYS-LENGTH-MM', 'name' => 'میلی‌متر', 'category' => 'length', 'dimension' => 'length', 'symbol' => 'mm', 'ucum_code' => 'mm', 'factor_to_base' => '1.0000', 'description' => 'واحد پایه طول.'],
            ['code' => 'SYS-LENGTH-CM', 'name' => 'سانتی‌متر', 'category' => 'length', 'dimension' => 'length', 'symbol' => 'cm', 'ucum_code' => 'cm', 'factor_to_base' => '10.0000', 'description' => 'هر سانتی‌متر برابر ۱۰ میلی‌متر است.'],
            ['code' => 'SYS-LENGTH-M', 'name' => 'متر', 'category' => 'length', 'dimension' => 'length', 'symbol' => 'm', 'ucum_code' => 'm', 'factor_to_base' => '1000.0000', 'description' => 'هر متر برابر ۱۰۰۰ میلی‌متر است.'],
            ['code' => 'SYS-LENGTH-KM', 'name' => 'کیلومتر', 'category' => 'length', 'dimension' => 'length', 'symbol' => 'km', 'ucum_code' => 'km', 'factor_to_base' => '1000000.0000', 'description' => 'هر کیلومتر برابر ۱۰۰۰ متر است.'],

            ['code' => 'SYS-AREA-CM2', 'name' => 'سانتی‌متر مربع', 'category' => 'area', 'dimension' => 'area', 'symbol' => 'cm²', 'ucum_code' => 'cm2', 'factor_to_base' => '0.0001', 'description' => 'هر سانتی‌متر مربع برابر ۰٫۰۰۰۱ متر مربع است.'],
            ['code' => 'SYS-AREA-M2', 'name' => 'متر مربع', 'category' => 'area', 'dimension' => 'area', 'symbol' => 'm²', 'ucum_code' => 'm2', 'factor_to_base' => '1.0000', 'description' => 'واحد پایه سطح.'],
        ];
    }

    /** @return array<string, array<int, string>> */
    public static function legacyNameAliases(): array
    {
        return [
            'SYS-MASS-MG' => ['mg', 'milligram', 'milligrams'],
            'SYS-MASS-G' => ['g', 'gram', 'grams'],
            'SYS-MASS-KG' => ['kg', 'kilogram', 'kilograms'],
            'SYS-MASS-T' => ['t', 'ton', 'tonne', 'metric ton'],
            'SYS-COUNT-EACH' => ['each', 'ea', 'pc', 'pcs', 'piece', 'pieces'],
            'SYS-COUNT-GRAIN' => ['grain', 'grains'],
            'SYS-COUNT-PAIR' => ['pair', 'pairs'],
            'SYS-COUNT-HAND' => ['hand', 'hands'],
            'SYS-COUNT-DOZEN' => ['dozen', 'dz'],
            'SYS-PACK-PACK' => ['pack', 'packet', 'package'],
            'SYS-PACK-BOX' => ['box', 'boxes'],
            'SYS-PACK-CARTON' => ['carton', 'cartons', 'ctn'],
            'SYS-PACK-ENVELOPE' => ['envelope', 'envelopes'],
            'SYS-PACK-BAG' => ['bag', 'bags'],
            'SYS-PACK-BOTTLE' => ['bottle', 'bottles'],
            'SYS-PACK-CAN' => ['can', 'cans'],
            'SYS-PACK-CONTAINER' => ['container', 'containers'],
            'SYS-PACK-ROLL' => ['roll', 'rolls'],
            'SYS-PACK-BUNDLE' => ['bundle', 'bundles'],
            'SYS-PACK-PALLET' => ['pallet', 'pallets'],
            'SYS-VOLUME-ML' => ['ml', 'milliliter', 'milliliters'],
            'SYS-VOLUME-L' => ['l', 'liter', 'liters', 'litre', 'litres'],
            'SYS-VOLUME-M3' => ['m3', 'm³', 'cubic meter', 'cubic metre'],
            'SYS-LENGTH-MM' => ['mm', 'millimeter', 'millimeters'],
            'SYS-LENGTH-CM' => ['cm', 'centimeter', 'centimeters'],
            'SYS-LENGTH-M' => ['m', 'meter', 'meters', 'metre', 'metres'],
            'SYS-LENGTH-KM' => ['km', 'kilometer', 'kilometers'],
            'SYS-AREA-CM2' => ['cm2', 'cm²', 'square centimeter', 'square centimetre'],
            'SYS-AREA-M2' => ['m2', 'm²', 'square meter', 'square metre'],
        ];
    }

    /** @return array<int, string> */
    public static function namesForDefinition(array $definition): array
    {
        $aliases = self::legacyNameAliases()[$definition['code']] ?? [];

        return array_values(array_unique([
            (string) $definition['name'],
            ...$aliases,
        ]));
    }

    /** @return array<string, string|null>|null */
    public static function definitionForLegacyName(string $name): ?array
    {
        $normalized = mb_strtolower(trim($name));

        foreach (self::defaults() as $definition) {
            foreach (self::namesForDefinition($definition) as $candidate) {
                if ($normalized === mb_strtolower(trim($candidate))) {
                    return $definition;
                }
            }
        }

        return null;
    }

    public static function canonicalNameForLegacyName(string $name): ?string
    {
        $definition = self::definitionForLegacyName($name);

        return $definition ? (string) $definition['name'] : null;
    }

    /** @return array<string, string> */
    public static function ucumDimensions(): array
    {
        return [
            'mg' => 'mass', 'g' => 'mass', 'kg' => 'mass', 't' => 'mass',
            'mL' => 'volume', 'L' => 'volume', 'm3' => 'volume',
            'mm' => 'length', 'cm' => 'length', 'm' => 'length', 'km' => 'length',
            'cm2' => 'area', 'm2' => 'area',
        ];
    }

    public static function convert(string|int|float $quantity, object $from, object $to): string
    {
        if ((string) ($from->dimension ?? '') !== (string) ($to->dimension ?? '')) {
            throw ValidationException::withMessages([
                'unit_id' => 'تبدیل خودکار فقط میان واحدهای دارای بُعد یکسان مجاز است.',
            ]);
        }

        if (($from->factor_to_base ?? null) === null || ($to->factor_to_base ?? null) === null) {
            throw ValidationException::withMessages([
                'unit_id' => 'برای این واحد ضریب عمومی تعریف نشده است؛ ضریب اختصاصی محصول لازم است.',
            ]);
        }

        try {
            if (Decimal::compare($quantity, '0') < 0) {
                throw new InvalidArgumentException('Negative quantities are not convertible.');
            }

            $converted = Decimal::multiplyDivide(
                (string) $quantity,
                (string) $from->factor_to_base,
                (string) $to->factor_to_base,
            );

            if (Decimal::compare($quantity, '0') > 0 && Decimal::compare($converted, '0') === 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'دقت چهار رقم اعشار برای این تبدیل کافی نیست؛ مقدار یا واحد پایه را بازبینی کنید.',
                ]);
            }

            return $converted;
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'quantity' => 'مقدار یا ضریب تبدیل خارج از محدوده دقت مجاز است.',
            ]);
        }
    }
}
