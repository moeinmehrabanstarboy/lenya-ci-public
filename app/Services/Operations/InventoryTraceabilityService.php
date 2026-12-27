<?php

namespace App\Services\Operations;

use App\Models\User;
use App\Support\Operations\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryTraceabilityService
{
    private const SUPPORTED_TRACEABILITY_AIS = [
        '01', '02', '03', '10', '11', '13', '15', '16', '17', '21',
    ];

    /**
     * Attach validated lot/serial identities to an immutable inbound movement.
     *
     * The caller must be inside the purchase-receipt transaction. The movement
     * is the source of quantity and direction; client-supplied product or
     * warehouse identifiers are never trusted here.
     *
     * @param  array<int, array{raw_value: string, quantity: string, format?: string|null}>  $scans
     */
    public function attachPurchaseReceipt(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $movementId,
        User $actor,
        array $scans,
    ): void {
        if ($scans === []) {
            return;
        }

        if (count($scans) > 100) {
            $this->invalid('برای هر قلم دریافت حداکثر ۱۰۰ شناسه ردیابی مجاز است.');
        }

        $movement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('id', $movementId)
            ->lockForUpdate()
            ->first(['id', 'type', 'quantity']);

        if (! $movement || $movement->type !== 'purchase_receipt'
            || Decimal::compare((string) $movement->quantity, '0') <= 0) {
            $this->invalid('ردیابی فقط به گردش ورود معتبر خرید متصل می‌شود.');
        }

        $allocations = [];
        $totalQuantity = '0.0000';
        $seenKinds = [];

        foreach ($scans as $scan) {
            if (! is_array($scan)
                || ! is_string($scan['raw_value'] ?? null)
                || ! is_scalar($scan['quantity'] ?? null)
                || (isset($scan['format']) && ! is_string($scan['format']))) {
                $this->invalid('ساختار شناسه ردیابی معتبر نیست.');
            }

            $rawValue = trim($scan['raw_value']);
            $format = isset($scan['format']) ? trim($scan['format']) : null;

            try {
                $rawValue = BarcodeValue::assertValid($rawValue, $format);
                $attributes = BarcodeValue::parseGs1($rawValue);
            } catch (ValidationException) {
                $this->invalid('ساختار شناسه GS1 برای ثبت ردیابی معتبر نیست.');
            }

            try {
                $quantity = Decimal::add(trim((string) $scan['quantity']), '0');
            } catch (\\InvalidArgumentException) {
                $this->invalid('مقدار ردیابی باید یک عدد معتبر با حداکثر چهار رقم اعشار باشد.');
            }

            if (Decimal::compare($quantity, '0') <= 0) {
                $this->invalid('مقدار شناسه ردیابی باید بیشتر از صفر باشد.');
            }

            $unsupported = array_diff(
                array_keys($attributes),
                self::SUPPORTED_TRACEABILITY_AIS,
            );
            if ($unsupported !== []) {
                $this->invalid('این اسکن GS1 دارای ویژگی‌هایی است که هنوز در رسید خرید قابل ثبت نیست؛ داده‌ای حذف نشد.');
            }

            $gtin = $attributes['01'] ?? $attributes['02'] ?? $attributes['03'] ?? null;
            if (! is_string($gtin) || $gtin === '') {
                $this->invalid('شناسه ردیابی باید همراه GTIN معتبر همان کالا باشد.');
            }

            $this->assertProductOwnsGtin($tenantId, $workspaceId, $productId, $gtin);

            $serial = $attributes['21'] ?? null;
            $lot = $attributes['10'] ?? null;
            if (! is_string($serial) && ! is_string($lot)) {
                $this->invalid('برای ثبت ردیابی، شماره بچ GS1 (10) یا سریال GS1 (21) لازم است.');
            }

            $kind = is_string($serial) ? 'serial' : 'lot';
            $identifier = is_string($serial) ? $serial : $lot;

            if ($kind === 'serial' && Decimal::compare($quantity, '1.0000') !== 0) {
                $this->invalid('هر شماره سریال فقط یک واحد کالا را شناسایی می‌کند.');
            }

            $seenKinds[$kind] = true;
            $identityHash = hash('sha256', $identifier);
            $metadata = [
                'kind' => $kind,
                'identifier' => $identifier,
                'identifier_hash' => $identityHash,
                'lot_code' => is_string($lot) ? $lot : null,
                'expiry_ai' => $attributes['17'] ?? null,
                'production_ai' => $attributes['11'] ?? null,
                'packaging_ai' => $attributes['13'] ?? null,
                'best_before_ai' => $attributes['15'] ?? null,
                'sell_by_ai' => $attributes['16'] ?? null,
            ];
            $identityKey = $kind.':'.$identityHash;

            if (isset($allocations[$identityKey])) {
                if ($kind === 'serial') {
                    $this->invalid('یک شماره سریال در همین رسید بیش از یک‌بار اسکن شده است.');
                }
                foreach ($metadata as $key => $value) {
                    if ($allocations[$identityKey][$key] !== $value) {
                        $this->invalid('اطلاعات یک بچ در اسکن‌های یک رسید با هم سازگار نیست.');
                    }
                }
                $allocations[$identityKey]['quantity'] = Decimal::add(
                    $allocations[$identityKey]['quantity'],
                    $quantity,
                );
            } else {
                $allocations[$identityKey] = [
                    ...$metadata,
                    'quantity' => $quantity,
                ];
            }

            $totalQuantity = Decimal::add($totalQuantity, $quantity);
        }

        if (count($seenKinds) !== 1) {
            $this->invalid('در یک ردیف رسید، ثبت هم‌زمان شناسه بچ و سریال مستقل مجاز نیست؛ واحدها را در ردیف‌های جداگانه دریافت کنید.');
        }

        if (Decimal::compare($totalQuantity, (string) $movement->quantity) !== 0) {
            $this->invalid('جمع مقدار بچ‌ها یا سریال‌های اسکن‌شده باید دقیقاً با مقدار دریافتی برابر باشد.');
        }

        // applyStock already holds this product row inside the caller's
        // transaction. Lock again explicitly to serialize identity creation.
        $product = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $productId)
            ->lockForUpdate()
            ->first(['id', 'track_inventory']);

        if (! $product || ! $product->track_inventory) {
            $this->invalid('ردیابی فقط برای کالای دارای کنترل موجودی مجاز است.');
        }

        foreach ($allocations as $allocation) {
            $unit = DB::table('operations_inventory_traceability_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $productId)
                ->where('kind', $allocation['kind'])
                ->where('identifier_hash', $allocation['identifier_hash'])
                ->lockForUpdate()
                ->first();

            $metadata = [
                'lot_code' => $allocation['lot_code'],
                'expiry_ai' => $allocation['expiry_ai'],
                'production_ai' => $allocation['production_ai'],
                'packaging_ai' => $allocation['packaging_ai'],
                'best_before_ai' => $allocation['best_before_ai'],
                'sell_by_ai' => $allocation['sell_by_ai'],
            ];

            if ($unit) {
                if ((string) $unit->identifier !== $allocation['identifier']) {
                    $this->invalid('شناسه ردیابی با مقدار ثبت‌شده دیگری در همین کاتالوگ برخورد کرده است.');
                }

                foreach ($metadata as $field => $value) {
                    if (($unit->{$field} === null ? null : (string) $unit->{$field}) !== $value) {
                        $this->invalid('اطلاعات بچ یا سریال ثبت‌شده تغییر کرده است؛ اصلاح تاریخچهٔ قبلی مجاز نیست.');
                    }
                }

                if ($allocation['kind'] === 'serial'
                    && DB::table('operations_inventory_movement_traceability')
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $workspaceId)
                        ->where('traceability_unit_id', $unit->id)
                        ->exists()) {
                    $this->invalid('این شماره سریال پیش‌تر در تاریخچه موجودی ثبت شده است.');
                }

                $unitId = (int) $unit->id;
            } else {
                $unitId = (int) DB::table('operations_inventory_traceability_units')->insertGetId([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'product_id' => $productId,
                    'kind' => $allocation['kind'],
                    'identifier' => $allocation['identifier'],
                    'identifier_hash' => $allocation['identifier_hash'],
                    ...$metadata,
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('operations_inventory_movement_traceability')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'product_id' => $productId,
                'movement_id' => $movementId,
                'traceability_unit_id' => $unitId,
                'quantity' => $allocation['quantity'],
                'created_by' => $actor->getKey(),
                'created_at' => now(),
            ]);
        }
    }

    private function assertProductOwnsGtin(
        int $tenantId,
        int $workspaceId,
        int $productId,
        string $gtin,
    ): void {
        $candidates = [$gtin];
        if (str_starts_with($gtin, '0')) {
            $candidates[] = substr($gtin, 1);
        }
        if (str_starts_with($gtin, '00')) {
            $candidates[] = substr($gtin, 2);
        }
        $candidates = array_values(array_unique($candidates));
        $hashes = array_map(static fn (string $value): string => hash('sha256', $value), $candidates);

        $registeredAlias = DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('status', 'active')
            ->whereIn('value_hash', $hashes)
            ->exists();

        $legacyBarcode = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $productId)
            ->value('barcode');
        $legacyMatch = is_string($legacyBarcode)
            && in_array(BarcodeValue::normalize($legacyBarcode), $candidates, true);

        if (! $registeredAlias && ! $legacyMatch) {
            $this->invalid('GTIN اسکن‌شده به این کالا تعلق ندارد یا شناسه فعال آن ثبت نشده است.');
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages([
            'items' => $message,
        ]);
    }
}
