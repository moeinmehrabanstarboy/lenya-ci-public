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
            } catch (\InvalidArgumentException) {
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

    /**
     * Carry the available lot/serial allocations across a same-workspace
     * warehouse transfer. Traceable stock moves first using FEFO, with
     * non-expiring identities ordered by their original registration.
     *
     * The surrounding inventory transaction owns both stock movements.
     */
    public function mirrorWarehouseTransfer(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $fromWarehouseId,
        int $toWarehouseId,
        int $outMovementId,
        int $inMovementId,
        User $actor,
    ): void {
        $this->mirrorInventoryTransfer(
            $tenantId,
            $workspaceId,
            $productId,
            $fromWarehouseId,
            $toWarehouseId,
            $outMovementId,
            $inMovementId,
            $actor,
            'transfer_out',
            'transfer_in',
            'warehouse_transfer',
        );
    }

    /**
     * Mirror the shipped-to-transit or transit-to-destination pair of an
     * approved branch transfer. The service caller controls the phase.
     */
    public function mirrorBranchTransfer(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $fromWarehouseId,
        int $toWarehouseId,
        int $outMovementId,
        int $inMovementId,
        User $actor,
        string $phase,
    ): void {
        [$sourceType, $destinationType] = match ($phase) {
            'ship' => ['branch_transfer_out', 'branch_transfer_in_transit'],
            'receive' => ['branch_transfer_out_transit', 'branch_transfer_received'],
            default => [null, null],
        };

        if (! is_string($sourceType) || ! is_string($destinationType)) {
            $this->invalid('مرحله انتقال بین‌شعبه‌ای برای ثبت ردیابی معتبر نیست.');
        }

        $this->mirrorInventoryTransfer(
            $tenantId,
            $workspaceId,
            $productId,
            $fromWarehouseId,
            $toWarehouseId,
            $outMovementId,
            $inMovementId,
            $actor,
            $sourceType,
            $destinationType,
            'branch_operation_transfer',
        );
    }

    private function mirrorInventoryTransfer(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $fromWarehouseId,
        int $toWarehouseId,
        int $outMovementId,
        int $inMovementId,
        User $actor,
        string $sourceMovementType,
        string $destinationMovementType,
        string $referenceType,
    ): void {
        if ($fromWarehouseId === $toWarehouseId) {
            $this->invalid('انبارهای مبدأ و مقصد ردیابی باید متفاوت باشند.');
        }

        $sourceMovement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $fromWarehouseId)
            ->where('id', $outMovementId)
            ->lockForUpdate()
            ->first(['id', 'type', 'quantity', 'reference_type', 'reference_id', 'idempotency_key']);

        $destinationMovement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $toWarehouseId)
            ->where('id', $inMovementId)
            ->lockForUpdate()
            ->first(['id', 'type', 'quantity', 'reference_type', 'reference_id']);

        if (! $sourceMovement || ! $destinationMovement
            || $sourceMovement->type !== $sourceMovementType
            || $destinationMovement->type !== $destinationMovementType
            || Decimal::compare((string) $sourceMovement->quantity, '0') >= 0
            || Decimal::compare((string) $destinationMovement->quantity, '0') <= 0
            || Decimal::compare(
                substr((string) $sourceMovement->quantity, 1),
                (string) $destinationMovement->quantity,
            ) !== 0
            || $sourceMovement->reference_type !== $referenceType
            || $destinationMovement->reference_type !== $referenceType
            || $sourceMovement->reference_id !== $destinationMovement->reference_id) {
            $this->invalid('گردش‌های خروج و ورود انتقال برای ردیابی معتبر نیستند.');
        }

        $alreadyAttached = DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereIn('movement_id', [$outMovementId, $inMovementId])
            ->exists();

        if ($alreadyAttached) {
            $this->invalid('ردیابی این انتقال قبلاً ثبت شده است.');
        }

        // A branch transfer's transit warehouse can contain several items
        // for the same product. On receipt, copy the exact allocations from
        // this item's own inbound transit movement; never rerun FEFO across
        // every item in the shared transit warehouse.
        if ($sourceMovementType === 'branch_transfer_out_transit') {
            $outKey = (string) $sourceMovement->idempotency_key;
            if (! str_ends_with($outKey, '-transit-out')) {
                $this->invalid('شناسه گردش خروج از انبار واسط معتبر نیست.');
            }

            $inboundKey = substr($outKey, 0, -strlen('-transit-out')).'-transit-in';
            $shippedMovement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $productId)
                ->where('warehouse_id', $fromWarehouseId)
                ->where('type', 'branch_transfer_in_transit')
                ->where('reference_type', $referenceType)
                ->where('reference_id', $sourceMovement->reference_id)
                ->where('idempotency_key', $inboundKey)
                ->lockForUpdate()
                ->first(['id', 'quantity']);

            if (! $shippedMovement
                || Decimal::compare(
                    (string) $shippedMovement->quantity,
                    (string) $destinationMovement->quantity,
                ) !== 0) {
                $this->invalid('گردش ورودی متناظر با همین قلم انتقال بین‌شعبه‌ای پیدا نشد.');
            }

            $shippedAllocations = DB::table('operations_inventory_movement_traceability')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $productId)
                ->where('movement_id', $shippedMovement->id)
                ->orderBy('id')
                ->get(['traceability_unit_id', 'quantity']);

            foreach ($shippedAllocations as $allocation) {
                foreach ([$outMovementId, $inMovementId] as $movementId) {
                    DB::table('operations_inventory_movement_traceability')->insert([
                        'tenant_id' => $tenantId,
                        'workspace_id' => $workspaceId,
                        'product_id' => $productId,
                        'movement_id' => $movementId,
                        'traceability_unit_id' => (int) $allocation->traceability_unit_id,
                        'quantity' => Decimal::add((string) $allocation->quantity, '0'),
                        'created_by' => $actor->getKey(),
                        'created_at' => now(),
                    ]);
                }
            }

            return;
        }

        $availableUnits = DB::table('operations_inventory_traceability_units as units')
            ->join('operations_inventory_movement_traceability as allocations', function ($join): void {
                $join->on('allocations.traceability_unit_id', '=', 'units.id')
                    ->on('allocations.tenant_id', '=', 'units.tenant_id')
                    ->on('allocations.workspace_id', '=', 'units.workspace_id')
                    ->on('allocations.product_id', '=', 'units.product_id');
            })
            ->join('operations_inventory_movements as movements', function ($join): void {
                $join->on('movements.id', '=', 'allocations.movement_id')
                    ->on('movements.tenant_id', '=', 'allocations.tenant_id')
                    ->on('movements.workspace_id', '=', 'allocations.workspace_id')
                    ->on('movements.product_id', '=', 'allocations.product_id');
            })
            ->where('units.tenant_id', $tenantId)
            ->where('units.workspace_id', $workspaceId)
            ->where('units.product_id', $productId)
            ->where('movements.warehouse_id', $fromWarehouseId)
            ->groupBy(
                'units.id',
                'units.kind',
                'units.identifier',
                'units.expiry_ai',
                'units.best_before_ai',
                'units.sell_by_ai',
            )
            ->havingRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) > 0',
            )
            ->orderBy('units.id')
            ->select([
                'units.id as traceability_unit_id',
                'units.kind',
                'units.identifier',
                'units.expiry_ai',
                'units.best_before_ai',
                'units.sell_by_ai',
            ])
            ->selectRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) as available_quantity',
            )
            ->get();

        $currentYear = (int) gmdate('Y');
        $availableUnits = $availableUnits->sort(
            static function (object $left, object $right) use ($currentYear): int {
                $dateKey = static function (object $unit) use ($currentYear): string {
                    $keys = [];
                    foreach (['expiry_ai', 'best_before_ai', 'sell_by_ai'] as $field) {
                        $encoded = $unit->{$field};
                        if (! is_string($encoded) || $encoded === '') {
                            continue;
                        }

                        try {
                            $keys[] = BarcodeValue::gs1DateSortKey($encoded, $currentYear);
                        } catch (\Throwable) {
                            // Invalid historical metadata sorts after valid dates;
                            // it must not change the order of valid traceable stock.
                        }
                    }

                    return $keys === [] ? '99999999' : min($keys);
                };

                $dateComparison = strcmp($dateKey($left), $dateKey($right));
                return $dateComparison !== 0
                    ? $dateComparison
                    : ((int) $left->traceability_unit_id <=> (int) $right->traceability_unit_id);
            },
        )->values();

        $remaining = (string) $destinationMovement->quantity;
        $allocations = [];

        foreach ($availableUnits as $unit) {
            if (Decimal::compare($remaining, '0') <= 0) {
                break;
            }

            $available = Decimal::add((string) $unit->available_quantity, '0');
            if (Decimal::compare($available, '0') <= 0) {
                continue;
            }

            if ($unit->kind === 'serial') {
                if (Decimal::compare($available, '1.0000') !== 0
                    || Decimal::compare($remaining, '1.0000') < 0) {
                    if (Decimal::compare($remaining, '1.0000') < 0) {
                        $this->invalid('انتقال بخشی از یک واحد دارای شماره سریال مجاز نیست.');
                    }

                    $this->invalid('مانده شماره سریال با گردش‌های قبلی سازگار نیست.');
                }
                $allocationQuantity = '1.0000';
            } else {
                $allocationQuantity = Decimal::compare($available, $remaining) <= 0
                    ? $available
                    : $remaining;
            }

            $allocations[] = [
                'traceability_unit_id' => (int) $unit->traceability_unit_id,
                'quantity' => $allocationQuantity,
            ];
            $remaining = Decimal::subtract($remaining, $allocationQuantity);
        }

        foreach ($allocations as $allocation) {
            foreach ([$outMovementId, $inMovementId] as $movementId) {
                DB::table('operations_inventory_movement_traceability')->insert([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'product_id' => $productId,
                    'movement_id' => $movementId,
                    'traceability_unit_id' => $allocation['traceability_unit_id'],
                    'quantity' => $allocation['quantity'],
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                ]);
            }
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
