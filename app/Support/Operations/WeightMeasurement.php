<?php

namespace App\Support\Operations;

use Illuminate\Validation\ValidationException;

final class WeightMeasurement
{
    /**
     * @param  array<string, mixed>  $line
     * @return array{quantity:string,gross_weight:?string,tare_weight:?string,net_weight:?string,weight_unit:?string,weight_method:?string,weight_recorded_by:?int,weight_recorded_at:mixed}
     */
    public function normalize(array $line, string $productUnit, int $actorId): array
    {
        $hasWeight = array_key_exists('weight_method', $line)
            || array_key_exists('gross_weight', $line)
            || array_key_exists('tare_weight', $line)
            || array_key_exists('net_weight', $line)
            || array_key_exists('weight_unit', $line);

        if (! $hasWeight) {
            return [
                'quantity' => (string) $line['quantity'],
                'gross_weight' => null,
                'tare_weight' => null,
                'net_weight' => null,
                'weight_unit' => null,
                'weight_method' => null,
                'weight_recorded_by' => null,
                'weight_recorded_at' => null,
            ];
        }

        $method = (string) ($line['weight_method'] ?? '');
        $unit = strtolower(trim((string) ($line['weight_unit'] ?? '')));
        $targetUnit = strtolower(trim($productUnit));
        if ($unit === '' || $targetUnit === '') {
            throw ValidationException::withMessages([
                'weight_unit' => 'واحد وزن الزامی است.',
            ]);
        }

        if (! in_array($unit, ['g', 'kg'], true) || ! in_array($targetUnit, ['g', 'kg'], true)) {
            throw ValidationException::withMessages([
                'weight_unit' => 'ثبت وزن فقط برای کالاهایی با واحد پایه گرم یا کیلوگرم مجاز است.',
            ]);
        }

        if ($method === 'gross_tare') {
            $gross = (string) ($line['gross_weight'] ?? '');
            $tare = (string) ($line['tare_weight'] ?? '');

            $this->assertPositive($gross, 'gross_weight');
            $this->assertNonNegative($tare, 'tare_weight');

            if (Decimal::compare($gross, $tare) <= 0) {
                throw ValidationException::withMessages([
                    'gross_weight' => 'وزن ناخالص باید از وزن ظرف یا بسته بیشتر باشد.',
                ]);
            }

            $net = Decimal::subtract($gross, $tare);
            $quantity = $this->convertToProductUnit($net, $unit, $targetUnit);

            return [
                'quantity' => $quantity,
                'gross_weight' => $gross,
                'tare_weight' => $tare,
                'net_weight' => $net,
                'weight_unit' => $unit,
                'weight_method' => $method,
                'weight_recorded_by' => $actorId,
                'weight_recorded_at' => now(),
            ];
        }

        if ($method === 'net') {
            $net = (string) ($line['net_weight'] ?? '');
            $this->assertPositive($net, 'net_weight');

            return [
                'quantity' => $this->convertToProductUnit($net, $unit, $targetUnit),
                'gross_weight' => null,
                'tare_weight' => null,
                'net_weight' => $net,
                'weight_unit' => $unit,
                'weight_method' => $method,
                'weight_recorded_by' => $actorId,
                'weight_recorded_at' => now(),
            ];
        }

        throw ValidationException::withMessages([
            'weight_method' => 'روش ثبت وزن معتبر نیست.',
        ]);
    }

    private function convertToProductUnit(string $amount, string $inputUnit, string $productUnit): string
    {
        if ($inputUnit === $productUnit) {
            return $amount;
        }

        if ($inputUnit === 'g' && $productUnit === 'kg') {
            return Decimal::multiply($amount, '0.001');
        }

        if ($inputUnit === 'kg' && $productUnit === 'g') {
            return Decimal::multiply($amount, '1000');
        }

        throw ValidationException::withMessages([
            'weight_unit' => 'تبدیل این واحد وزن به واحد کالای انتخاب‌شده پشتیبانی نمی‌شود. از g یا kg سازگار استفاده کنید.',
        ]);
    }

    private function assertPositive(string $value, string $field): void
    {
        if (! preg_match('/^\d{1,16}(?:\.\d{1,4})?$/', $value) || Decimal::compare($value, '0.0000') <= 0) {
            throw ValidationException::withMessages([$field => 'مقدار وزن باید عددی معتبر و بیشتر از صفر باشد.']);
        }
    }

    private function assertNonNegative(string $value, string $field): void
    {
        if (! preg_match('/^\d{1,16}(?:\.\d{1,4})?$/', $value) || Decimal::compare($value, '0.0000') < 0) {
            throw ValidationException::withMessages([$field => 'مقدار وزن ظرف باید عددی معتبر و صفر یا بیشتر باشد.']);
        }
    }
}
