<?php

namespace App\Services\Operations;

use App\Support\Operations\Decimal;
use App\Support\Operations\MeasurementUnitCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MeasurementUnitConversionService
{
    /**
     * @return array{quantity:string,factor:string,source_unit:object,target_unit:object}
     */
    public function toStockUnit(
        int $tenantId,
        int $workspaceId,
        object $product,
        string|int|float $quantity,
        ?int $sourceUnitId = null,
        string $purpose = 'all',
    ): array {
        $targetUnitId = (int) ($product->unit_id ?? 0);
        $sourceUnitId ??= $targetUnitId;

        if ($targetUnitId < 1 || $sourceUnitId < 1) {
            throw ValidationException::withMessages([
                'unit_id' => 'واحد پایه کالا یا واحد ورودی معتبر نیست.',
            ]);
        }

        $source = DB::table('operations_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $sourceUnitId)
            ->first();
        $target = DB::table('operations_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $targetUnitId)
            ->first();

        if (! $source || ! $target || ($sourceUnitId !== $targetUnitId && $source->status !== 'active')) {
            throw ValidationException::withMessages([
                'unit_id' => 'واحد انتخاب‌شده فعال و متعلق به همین فضای کاری نیست.',
            ]);
        }

        if ($sourceUnitId === $targetUnitId) {
            return [
                'quantity' => Decimal::add((string) $quantity, '0'),
                'factor' => '1.0000',
                'source_unit' => $source,
                'target_unit' => $target,
            ];
        }

        if ((string) $source->dimension === (string) $target->dimension
            && $source->factor_to_base !== null
            && $target->factor_to_base !== null) {
            $factor = Decimal::divideToPrecision((string) $source->factor_to_base, (string) $target->factor_to_base, 10);
            $converted = MeasurementUnitCatalog::convert((string) $quantity, $source, $target);

            return [
                'quantity' => $converted,
                'factor' => $factor,
                'source_unit' => $source,
                'target_unit' => $target,
            ];
        }

        $mapping = DB::table('operations_product_unit_conversions')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', (int) $product->id)
            ->where('from_unit_id', $sourceUnitId)
            ->where('to_unit_id', $targetUnitId)
            ->whereIn('purpose', [$purpose, 'all'])
            ->where('status', 'active')
            ->orderByRaw('CASE WHEN purpose = ? THEN 0 ELSE 1 END', [$purpose])
            ->first();

        if (! $mapping) {
            throw ValidationException::withMessages([
                'unit_id' => 'تبدیل این واحد برای کالا تعریف نشده است؛ ضریب اختصاصی محصول را در کاتالوگ ثبت کنید.',
            ]);
        }

        try {
            $normalizedFactor = rtrim(rtrim((string) $mapping->factor, '0'), '.');
            $factor = Decimal::add($normalizedFactor !== '' ? $normalizedFactor : '0', '0');
            $converted = Decimal::multiply((string) $quantity, $factor);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages([
                'quantity' => 'مقدار یا ضریب تبدیل خارج از محدوده دقت مجاز است.',
            ]);
        }

        if (Decimal::compare((string) $quantity, '0') > 0 && Decimal::compare($converted, '0') === 0) {
            throw ValidationException::withMessages([
                'quantity' => 'مقدار پس از تبدیل با دقت فعلی صفر می‌شود؛ تعداد رقم اعشار یا واحد پایه را اصلاح کنید.',
            ]);
        }

        return [
            'quantity' => $converted,
            'factor' => $factor,
            'source_unit' => $source,
            'target_unit' => $target,
        ];
    }
}
