<?php

namespace App\\Services\\Operations;

use App\\Models\\User;
use App\\Support\\Operations\\Decimal;
use Carbon\\CarbonImmutable;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;

final class InventoryTraceabilityService
{
    /**
     * Verify that traceable free stock exactly reconciles with the canonical WAC balance.
     */
    public function assertBalance(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        string $expectedQuantity,
    ): void {
        $product = $this->product($tenantId, $workspaceId, $productId);
        if (($product->tracking_mode ?? 'none') === 'none') {
            return;
        }

        $units = DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->get(['remaining_quantity']);

        $traceQuantity = '0.0000';
        foreach ($units as $unit) {
            $traceQuantity = Decimal::add($traceQuantity, (string) $unit->remaining_quantity);
        }

        if (Decimal::compare($traceQuantity, $expectedQuantity) !== 0) {
            throw ValidationException::withMessages([
                'quantity' => 'مانده بچ/سریال با موجودی دفتر انبار یکسان نیست؛ ابتدا مغایرت رهگیری را بررسی کنید.',
            ]);
        }
    }

    /**
     * Register a purchase, adjustment or manufacturing receipt against a posted
     * stock movement. The inventory movement remains the valuation authority.
     *
     * @param array<string, mixed> $input
     */
    public function registerInbound(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        int $movementId,
        string $quantity,
        User $actor,
        string $sourceType,
        ?int $sourceId,
        ?int $sourceItemId,
        array $input,
    ): array {
        $product = $this->product($tenantId, $workspaceId, $productId);
        $mode = (string) ($product->tracking_mode ?? 'none');

        if ($mode === 'none') {
            $this->rejectUnexpectedTraceInput($input);

            return [];
        }

        $this->assertPositiveQuantity($quantity);
        $this->assertMovement($tenantId, $workspaceId, $productId, $warehouseId, $movementId, $quantity);
        $expiresOn = $this->expiry($input['expires_on'] ?? null);
        if ((bool) $product->requires_expiry_date && $expiresOn === null) {
            throw ValidationException::withMessages([
                'expires_on' => 'این کالا به ثبت تاریخ انقضا برای هر محموله نیاز دارد.',
            ]);
        }

        $allocations = [];
        if ($mode === 'lot') {
            $lotNumber = trim((string) ($input['lot_number'] ?? ''));
            if ($lotNumber === '' || mb_strlen($lotNumber) > 100) {
                throw ValidationException::withMessages([
                    'lot_number' => 'شماره بچ/لات معتبر برای ورود این کالا الزامی است.',
                ]);
            }

            $unitId = $this->insertUnit(
                $tenantId,
                $workspaceId,
                $productId,
                $warehouseId,
                'lot',
                $lotNumber,
                null,
                $expiresOn,
                $quantity,
                null,
                $sourceType,
                $sourceId,
                $sourceItemId,
                $actor,
            );
            $this->event(
                $tenantId,
                $workspaceId,
                $unitId,
                $movementId,
                'receipt',
                $quantity,
                null,
                $warehouseId,
                $sourceType,
                $sourceId,
                $sourceItemId,
                null,
                $actor,
            );
            $allocations[] = [
                'unit_id' => $unitId,
                'quantity' => $quantity,
                'lot_number' => $lotNumber,
                'serial_number' => null,
                'expires_on' => $expiresOn,
            ];

            return $allocations;
        }

        if ($mode !== 'serial') {
            throw ValidationException::withMessages([
                'tracking_mode' => 'شیوه رهگیری تعریف‌شده برای این کالا معتبر نیست.',
            ]);
        }

        if (Decimal::compare($quantity, (string) ((int) $quantity)) !== 0) {
            throw ValidationException::withMessages([
                'serial_numbers' => 'برای کالای سریالی، مقدار ورود باید عدد صحیح و برابر با تعداد شماره‌سریال‌ها باشد.',
            ]);
        }

        $serials = $input['serial_numbers'] ?? null;
        if (! is_array($serials) || count($serials) !== (int) $quantity || count($serials) > 1000) {
            throw ValidationException::withMessages([
                'serial_numbers' => 'برای هر واحد کالا باید دقیقاً یک شماره‌سریال مستقل ثبت شود.',
            ]);
        }

        $normalized = [];
        foreach ($serials as $serial) {
            $serial = trim((string) $serial);
            if ($serial === '' || mb_strlen($serial) > 100 || isset($normalized[$serial])) {
                throw ValidationException::withMessages([
                    'serial_numbers' => 'شماره‌سریال‌ها باید غیرخالی، یکتا و حداکثر ۱۰۰ نویسه باشند.',
                ]);
            }
            $normalized[$serial] = true;
        }

        $serialValues = array_keys($normalized);
        $existingSerial = DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->whereIn('serial_number', $serialValues)
            ->exists();
        if ($existingSerial) {
            throw ValidationException::withMessages([
                'serial_numbers' => 'یکی از شماره‌سریال‌ها قبلاً برای این کالا ثبت شده است.',
            ]);
        }

        foreach ($serialValues as $serial) {
            $unitId = $this->insertUnit(
                $tenantId,
                $workspaceId,
                $productId,
                $warehouseId,
                'serial',
                null,
                $serial,
                $expiresOn,
                '1.0000',
                null,
                $sourceType,
                $sourceId,
                $sourceItemId,
                $actor,
            );
            $this->event(
                $tenantId,
                $workspaceId,
                $unitId,
                $movementId,
                'receipt',
                '1.0000',
                null,
                $warehouseId,
                $sourceType,
                $sourceId,
                $sourceItemId,
                null,
                $actor,
            );
            $allocations[] = [
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'lot_number' => null,
                'serial_number' => $serial,
                'expires_on' => $expiresOn,
            ];
        }

        return $allocations;
    }

    /**
     * Consume lots by FEFO or individual serials. The caller must perform the
     * stock movement in the same database transaction.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array{unit_id:int, quantity:string, lot_number:?string, serial_number:?string, expires_on:?string}>
     */
    /**
     * Resolve immutable lot/serial identities that a standalone reservation will hold.
     * Active reservations are subtracted from each trace unit before it can be allocated.
     *
     * @param array{lot_number?:string|null,serial_numbers?:array<int,string>} $selection
     * @return array<int, array{unit_id:int,quantity:string}>
     */
    public function resolveReservationAllocations(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        string $quantity,
        array $selection = [],
    ): array {
        $product = $this->product($tenantId, $workspaceId, $productId);
        $mode = (string) ($product->tracking_mode ?? 'none');
        $lotNumber = trim((string) ($selection['lot_number'] ?? ''));
        $serialNumbers = $selection['serial_numbers'] ?? [];

        if (! is_array($serialNumbers)) {
            throw ValidationException::withMessages([
                'serial_numbers' => 'فهرست شماره‌سریال‌ها معتبر نیست.',
            ]);
        }

        $serialNumbers = array_map(
            static fn (mixed $value): string => is_string($value) ? trim($value) : '',
            $serialNumbers,
        );
        $serialNumbers = array_values(array_filter($serialNumbers, static fn (string $value): bool => $value !== ''));

        if ($mode === 'none') {
            if ($lotNumber !== '' || $serialNumbers !== []) {
                throw ValidationException::withMessages([
                    'items' => 'برای کالای بدون رهگیری نباید بچ یا شماره‌سریال انتخاب شود.',
                ]);
            }

            return [];
        }

        $this->assertPositiveQuantity($quantity);
        $query = DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('tracking_mode', $mode)
            ->where('remaining_quantity', '>', 0)
            ->where(function ($query): void {
                $query->whereNull('expires_on')
                    ->orWhereDate('expires_on', '>=', CarbonImmutable::today()->toDateString());
            });

        if ($mode === 'lot') {
            if ($serialNumbers !== []) {
                throw ValidationException::withMessages([
                    'serial_numbers' => 'برای کالای بچ‌محور شماره‌سریال ثبت نمی‌شود.',
                ]);
            }

            if ($lotNumber !== '') {
                if (mb_strlen($lotNumber) > 100) {
                    throw ValidationException::withMessages([
                        'lot_number' => 'شماره بچ/لات حداکثر می‌تواند ۱۰۰ نویسه باشد.',
                    ]);
                }

                $query->where('lot_number', $lotNumber);
            }
        } elseif ($mode === 'serial') {
            if ($lotNumber !== '') {
                throw ValidationException::withMessages([
                    'lot_number' => 'برای کالای سریالی شماره بچ انتخاب نمی‌شود.',
                ]);
            }

            if (Decimal::compare($quantity, (string) ((int) $quantity)) !== 0
                || Decimal::compare($quantity, '500.0000') > 0
                || count($serialNumbers) !== (int) $quantity
                || count(array_unique($serialNumbers)) !== count($serialNumbers)
                || $serialNumbers === []
                || collect($serialNumbers)->contains(static fn (string $serial): bool => mb_strlen($serial) > 100)) {
                throw ValidationException::withMessages([
                    'serial_numbers' => 'برای هر واحد سریالی دقیقاً یک شماره‌سریال یکتا و معتبر وارد کنید.',
                ]);
            }

            $query->whereIn('serial_number', $serialNumbers);
        } else {
            throw ValidationException::withMessages([
                'items' => 'نوع رهگیری محصول برای رزرو مستقل معتبر نیست.',
            ]);
        }

        $units = $query
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_on')
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($mode === 'serial') {
            if ($units->count() !== count($serialNumbers)) {
                throw ValidationException::withMessages([
                    'serial_numbers' => 'یکی از شماره‌سریال‌ها در این انبار موجود یا قابل تخصیص نیست.',
                ]);
            }

            $reserved = $this->reservedQuantitiesForUnits(
                $tenantId,
                $workspaceId,
                $units->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            );
            $allocations = [];

            foreach ($units as $unit) {
                $available = Decimal::subtract(
                    (string) $unit->remaining_quantity,
                    (string) ($reserved[(int) $unit->id] ?? '0.0000'),
                );

                if (Decimal::compare($available, '1.0000') < 0
                    || Decimal::compare((string) $unit->remaining_quantity, '1.0000') !== 0) {
                    throw ValidationException::withMessages([
                        'serial_numbers' => 'یکی از شماره‌سریال‌ها قبلاً رزرو شده یا موجودی قابل تخصیص ندارد.',
                    ]);
                }

                $allocations[] = [
                    'unit_id' => (int) $unit->id,
                    'quantity' => '1.0000',
                ];
            }

            return $allocations;
        }

        $reserved = $this->reservedQuantitiesForUnits(
            $tenantId,
            $workspaceId,
            $units->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );
        $remaining = $quantity;
        $allocations = [];

        foreach ($units as $unit) {
            if (Decimal::compare($remaining, '0') <= 0) {
                break;
            }

            $available = Decimal::subtract(
                (string) $unit->remaining_quantity,
                (string) ($reserved[(int) $unit->id] ?? '0.0000'),
            );
            if (Decimal::compare($available, '0') <= 0) {
                continue;
            }

            $take = Decimal::compare($available, $remaining) <= 0
                ? $available
                : $remaining;
            $allocations[] = [
                'unit_id' => (int) $unit->id,
                'quantity' => $take,
            ];
            $remaining = Decimal::subtract($remaining, $take);
        }

        if (Decimal::compare($remaining, '0') > 0) {
            throw ValidationException::withMessages([
                'stock' => $lotNumber !== ''
                    ? 'موجودی آزاد کافی در بچ انتخاب‌شده وجود ندارد.'
                    : 'موجودی آزاد بچ‌های معتبر و منقضی‌نشده برای رزرو کافی نیست.',
            ]);
        }

        return $allocations;
    }

    /**
     * Aggregate quantities held by active standalone reservations for the supplied trace units.
     *
     * @param array<int, int> $traceabilityUnitIds
     * @return array<int, string>
     */
    private function reservedQuantitiesForUnits(
        int $tenantId,
        int $workspaceId,
        array $traceabilityUnitIds,
        ?int $exceptReservationId = null,
    ): array {
        if ($traceabilityUnitIds === []) {
            return [];
        }

        // This must be a locking read: a transaction can begin before another
        // reservation commits while waiting on the same traceability-unit lock.
        // A normal aggregate SELECT may keep seeing the older REPEATABLE READ
        // snapshot and allocate the same identity twice.
        $rows = DB::table('operations_stock_reservation_traceability_allocations as allocations')
            ->join('operations_stock_reservations as reservations', function ($join): void {
                $join->on('reservations.id', '=', 'allocations.reservation_id')
                    ->on('reservations.tenant_id', '=', 'allocations.tenant_id')
                    ->on('reservations.workspace_id', '=', 'allocations.workspace_id');
            })
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
            ->whereIn('allocations.traceability_unit_id', $traceabilityUnitIds)
            ->where('reservations.status', 'reserved')
            ->when(
                $exceptReservationId !== null,
                fn ($query) => $query->where('reservations.id', '<>', $exceptReservationId),
            )
            ->orderBy('allocations.id')
            ->lockForUpdate()
            ->get([
                'allocations.traceability_unit_id',
                'allocations.quantity',
            ]);

        $reserved = [];
        foreach ($rows as $row) {
            $unitId = (int) $row->traceability_unit_id;
            $reserved[$unitId] = Decimal::add(
                $reserved[$unitId] ?? '0.0000',
                (string) $row->quantity,
            );
        }

        return $reserved;
    }

    public function consume(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        int $movementId,
        string $quantity,
        User $actor,
        string $eventType,
        string $sourceType,
        ?int $sourceId,
        ?int $sourceItemId,
        array $filters = [],
    ): array {
        $product = $this->product($tenantId, $workspaceId, $productId);
        $mode = (string) ($product->tracking_mode ?? 'none');
        if ($mode === 'none') {
            return [];
        }

        $this->assertPositiveQuantity($quantity);
        $this->assertMovement(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
            $movementId,
            '-'.$quantity,
            isset($filters['movement_reference_type']) ? (string) $filters['movement_reference_type'] : null,
            isset($filters['movement_reference_id']) ? (int) $filters['movement_reference_id'] : null,
        );
        $query = DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('tracking_mode', $mode)
            ->where('remaining_quantity', '>', 0);

        if (($filters['allow_expired'] ?? false) !== true) {
            $query->where(function ($query): void {
                $query->whereNull('expires_on')
                    ->orWhereDate('expires_on', '>=', CarbonImmutable::today()->toDateString());
            });
        }

        if (isset($filters['purchase_order_item_id'])) {
            $receiptItemIds = DB::table('operations_purchase_receipt_items')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('purchase_order_item_id', (int) $filters['purchase_order_item_id'])
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            if ($receiptItemIds === []) {
                throw ValidationException::withMessages([
                    'quantity' => 'محموله رهگیری‌شده‌ای برای ردیف خرید مرجع پیدا نشد.',
                ]);
            }
            $query->where('source_type', 'purchase_receipt_item')
                ->whereIn('source_item_id', $receiptItemIds);
        }

        if (isset($filters['origin_movement_id'])) {
            $traceUnitIds = DB::table('operations_inventory_traceability_events')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('inventory_movement_id', (int) $filters['origin_movement_id'])
                ->pluck('traceability_unit_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($traceUnitIds === []) {
                throw ValidationException::withMessages([
                    'quantity' => 'بچ/سریال ثبت‌شده در رسید اصلی برای برگشت پیدا نشد.',
                ]);
            }

            $query->whereIn('id', $traceUnitIds);
        }

        if (isset($filters['lot_number'])) {
            $query->where('lot_number', trim((string) $filters['lot_number']));
        }

        if (isset($filters['serial_numbers']) && is_array($filters['serial_numbers'])) {
            $query->whereIn('serial_number', array_values(array_unique($filters['serial_numbers'])));
        }

        $reservationId = isset($filters['reservation_id']) ? (int) $filters['reservation_id'] : null;
        $requestedAllocations = null;

        if (array_key_exists('traceability_allocations', $filters)) {
            if ($reservationId === null || $reservationId < 1
                || ! is_array($filters['traceability_allocations'])
                || $filters['traceability_allocations'] === []
                || count($filters['traceability_allocations']) > 500) {
                throw ValidationException::withMessages([
                    'reservation' => 'تخصیص رهگیری برای مصرف رزرو معتبر نیست.',
                ]);
            }

            $requestedAllocations = [];
            $requestedTotal = '0.0000';
            foreach ($filters['traceability_allocations'] as $allocation) {
                if (! is_array($allocation)) {
                    throw ValidationException::withMessages([
                        'reservation' => 'ساختار تخصیص بچ/سریال معتبر نیست.',
                    ]);
                }

                $unitId = filter_var($allocation['unit_id'] ?? null, FILTER_VALIDATE_INT);
                $rawQuantity = is_string($allocation['quantity'] ?? null)
                    || is_numeric($allocation['quantity'] ?? null)
                    ? trim((string) $allocation['quantity'])
                    : '';

                if ($unitId === false || $unitId < 1
                    || isset($requestedAllocations[$unitId])
                    || preg_match('/^\d+(?:\.\d{1,4})?$/D', $rawQuantity) !== 1) {
                    throw ValidationException::withMessages([
                        'reservation' => 'شناسه یا مقدار یکی از تخصیص‌های رهگیری معتبر نیست.',
                    ]);
                }

                $allocationQuantity = Decimal::add($rawQuantity, '0');
                if (Decimal::compare($allocationQuantity, '0') <= 0) {
                    throw ValidationException::withMessages([
                        'reservation' => 'مقدار تخصیص رهگیری باید بیشتر از صفر باشد.',
                    ]);
                }

                $requestedAllocations[$unitId] = $allocationQuantity;
                $requestedTotal = Decimal::add($requestedTotal, $allocationQuantity);
            }

            if (Decimal::compare($requestedTotal, $quantity) !== 0) {
                throw ValidationException::withMessages([
                    'reservation' => 'مجموع تخصیص‌های رهگیری با مقدار رزرو یکسان نیست.',
                ]);
            }

            $storedAllocations = DB::table('operations_stock_reservation_traceability_allocations')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('reservation_id', $reservationId)
                ->get(['traceability_unit_id', 'quantity'])
                ->mapWithKeys(static fn (object $row): array => [
                    (int) $row->traceability_unit_id => (string) $row->quantity,
                ])
                ->all();

            if (count($storedAllocations) !== count($requestedAllocations)) {
                throw ValidationException::withMessages([
                    'reservation' => 'تخصیص رهگیری با سوابق تغییرناپذیر رزرو تطبیق ندارد.',
                ]);
            }

            foreach ($requestedAllocations as $unitId => $allocationQuantity) {
                if (! isset($storedAllocations[$unitId])
                    || Decimal::compare($storedAllocations[$unitId], $allocationQuantity) !== 0) {
                    throw ValidationException::withMessages([
                        'reservation' => 'مقدار یا شناسه یکی از تخصیص‌های رهگیری با سوابق رزرو تطبیق ندارد.',
                    ]);
                }
            }

            $query->whereIn('id', array_keys($requestedAllocations));
        } elseif ($reservationId !== null) {
            throw ValidationException::withMessages([
                'reservation' => 'شناسه رزرو بدون تخصیص دقیق رهگیری قابل مصرف نیست.',
            ]);
        }

        $units = $query
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_on')
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($mode === 'serial' && Decimal::compare($quantity, (string) ((int) $quantity)) !== 0) {
            throw ValidationException::withMessages([
                'quantity' => 'خروج کالای سریالی باید تعداد صحیح واحد کامل باشد.',
            ]);
        }

        $unitIds = $units->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        if ($requestedAllocations !== null && count($unitIds) !== count($requestedAllocations)) {
            throw ValidationException::withMessages([
                'reservation' => 'یکی از بچ‌ها یا شماره‌سریال‌های رزروشده دیگر برای این انبار در دسترس نیست.',
            ]);
        }

        $reservedByUnit = $this->reservedQuantitiesForUnits(
            $tenantId,
            $workspaceId,
            $unitIds,
            $reservationId,
        );

        $available = '0.0000';
        foreach ($units as $unit) {
            $free = Decimal::subtract(
                (string) $unit->remaining_quantity,
                (string) ($reservedByUnit[(int) $unit->id] ?? '0.0000'),
            );
            if (Decimal::compare($free, '0') > 0) {
                $available = Decimal::add($available, $free);
            }
        }
        if (Decimal::compare($available, $quantity) < 0) {
            throw ValidationException::withMessages([
                'quantity' => 'موجودی آزاد بچ/سریال‌های قابل استفاده برای این خروج کافی نیست؛ موجودی رزروشده یا منقضی‌شده قابل مصرف نیست.',
            ]);
        }

        $remaining = $quantity;
        $allocations = [];
        foreach ($units as $unit) {
            if (Decimal::compare($remaining, '0') <= 0) {
                break;
            }

            $free = Decimal::subtract(
                (string) $unit->remaining_quantity,
                (string) ($reservedByUnit[(int) $unit->id] ?? '0.0000'),
            );
            if (Decimal::compare($free, '0') <= 0) {
                continue;
            }

            if ($requestedAllocations !== null) {
                $take = $requestedAllocations[(int) $unit->id] ?? '0.0000';
                if (Decimal::compare($take, '0') <= 0) {
                    continue;
                }
                if (Decimal::compare($take, $free) > 0) {
                    throw ValidationException::withMessages([
                        'reservation' => 'موجودی آزاد یکی از بچ‌ها یا شماره‌سریال‌های رزروشده تغییر کرده است.',
                    ]);
                }
            } else {
                $take = Decimal::compare($free, $remaining) <= 0
                    ? $free
                    : $remaining;
            }
            if ($mode === 'serial' && Decimal::compare($take, '1.0000') !== 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'خروج سریالی فقط با شماره‌سریال‌های کامل انجام می‌شود.',
                ]);
            }

            $nextRemaining = Decimal::subtract((string) $unit->remaining_quantity, $take);
            DB::table('operations_inventory_traceability_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $unit->id)
                ->update([
                    'remaining_quantity' => $nextRemaining,
                    'updated_at' => now(),
                ]);
            $this->event(
                $tenantId,
                $workspaceId,
                (int) $unit->id,
                $movementId,
                $eventType,
                $take,
                $warehouseId,
                null,
                $sourceType,
                $sourceId,
                $sourceItemId,
                null,
                $actor,
            );
            $allocations[] = [
                'unit_id' => (int) $unit->id,
                'quantity' => $take,
                'lot_number' => $unit->lot_number,
                'serial_number' => $unit->serial_number,
                'expires_on' => $unit->expires_on,
            ];
            $remaining = Decimal::subtract($remaining, $take);
        }

        if (Decimal::compare($remaining, '0') !== 0) {
            throw ValidationException::withMessages([
                'reservation' => 'مصرف دقیق همه تخصیص‌های رهگیری رزرو انجام نشد.',
            ]);
        }

        return $allocations;
    }

    /**
     * Restore a sale return against the exact lot/serial allocations consumed
     * by the original sale item. Previously returned quantities are excluded.
     */
    public function restoreSaleReturn(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        int $movementId,
        int $saleOrderId,
        int $saleOrderItemId,
        string $quantity,
        User $actor,
        int $returnId,
    ): void {
        $product = $this->product($tenantId, $workspaceId, $productId);
        $mode = (string) ($product->tracking_mode ?? 'none');
        if ($mode === 'none') {
            return;
        }
        $this->assertPositiveQuantity($quantity);
        $this->assertMovement($tenantId, $workspaceId, $productId, $warehouseId, $movementId, $quantity, 'sale_return', $returnId);
        if ($mode === 'serial' && Decimal::compare($quantity, (string) ((int) $quantity)) !== 0) {
            throw ValidationException::withMessages(['quantity' => 'مرجوعی کالای سریالی باید شامل تعداد صحیح شماره‌سریال‌ها باشد.']);
        }

        $originalEvents = DB::table('operations_inventory_traceability_events')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('source_type', 'sale_order_item')
            ->where('source_id', $saleOrderId)
            ->where('source_item_id', $saleOrderItemId)
            ->where('event_type', 'sale_out')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remainingToRestore = $quantity;
        foreach ($originalEvents as $original) {
            if (Decimal::compare($remainingToRestore, '0') <= 0) {
                break;
            }

            $returnedEvents = DB::table('operations_inventory_traceability_events')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('reverses_event_id', $original->id)
                ->where('event_type', 'sale_return_in')
                ->lockForUpdate()
                ->get(['quantity']);
            $alreadyReturned = '0.0000';
            foreach ($returnedEvents as $returnedEvent) {
                $alreadyReturned = Decimal::add($alreadyReturned, (string) $returnedEvent->quantity);
            }
            $availableFromEvent = Decimal::subtract((string) $original->quantity, $alreadyReturned);
            if (Decimal::compare($availableFromEvent, '0') <= 0) {
                continue;
            }

            $take = Decimal::compare($availableFromEvent, $remainingToRestore) <= 0
                ? $availableFromEvent
                : $remainingToRestore;
            $unit = DB::table('operations_inventory_traceability_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $productId)
                ->where('id', $original->traceability_unit_id)
                ->lockForUpdate()
                ->first();
            if (! $unit) {
                throw ValidationException::withMessages([
                    'quantity' => 'سریال/بچ مرجع فروش برای بازگشت کالا پیدا نشد.',
                ]);
            }

            $targetUnitId = (int) $unit->id;
            if ($mode === 'serial') {
                if (Decimal::compare((string) $unit->remaining_quantity, '0') !== 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'شماره‌سریال قبلاً در موجودی آزاد دیگری قرار گرفته یا بازگشت قبلی دارد؛ بازگشت دوباره مجاز نیست.',
                    ]);
                }
                DB::table('operations_inventory_traceability_units')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $unit->id)
                    ->update([
                        'warehouse_id' => $warehouseId,
                        'remaining_quantity' => $take,
                        'updated_at' => now(),
                    ]);
            } elseif ((int) $unit->warehouse_id === $warehouseId) {
                $nextRemaining = Decimal::add((string) $unit->remaining_quantity, $take);
                if (Decimal::compare($nextRemaining, (string) $unit->received_quantity) > 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'مقدار بازگشت از مقدار ورودی اولیه همان بچ بیشتر است.',
                    ]);
                }
                DB::table('operations_inventory_traceability_units')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $unit->id)
                    ->update(['remaining_quantity' => $nextRemaining, 'updated_at' => now()]);
            } elseif ($mode === 'lot') {
                $targetUnitId = $this->insertUnit(
                    $tenantId,
                    $workspaceId,
                    $productId,
                    $warehouseId,
                    $mode,
                    $unit->lot_number,
                    null,
                    $unit->expires_on,
                    $take,
                    (int) $unit->id,
                    'sale_return',
                    $returnId,
                    $saleOrderItemId,
                    $actor,
                );
            } else {
                throw ValidationException::withMessages([
                    'quantity' => 'شیوه بازگردانی شناسه رهگیری معتبر نیست.',
                ]);
            }

            $this->event(
                $tenantId,
                $workspaceId,
                $targetUnitId,
                $movementId,
                'sale_return_in',
                $take,
                null,
                $warehouseId,
                'sale_return',
                $returnId,
                $saleOrderItemId,
                (int) $original->id,
                $actor,
            );
            $remainingToRestore = Decimal::subtract($remainingToRestore, $take);
        }

        if (Decimal::compare($remainingToRestore, '0') > 0) {
            throw ValidationException::withMessages([
                'quantity' => 'مقدار بازگشت از مقدار فروخته‌شده و رهگیری‌شده بیشتر است.',
            ]);
        }
    }

    /**
     * Move existing lot/serial identities between warehouses after the paired
     * source and destination inventory movements have been posted.
     */
    public function transfer(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $fromWarehouseId,
        int $toWarehouseId,
        int $outMovementId,
        int $inMovementId,
        string $quantity,
        User $actor,
        string $sourceType,
        int $sourceId,
        ?int $sourceItemId = null,
    ): void {
        $product = $this->product($tenantId, $workspaceId, $productId);
        $mode = (string) ($product->tracking_mode ?? 'none');
        if ($mode === 'none') {
            return;
        }
        if ($fromWarehouseId === $toWarehouseId) {
            throw ValidationException::withMessages(['warehouse_id' => 'انبار مبدأ و مقصد برای رهگیری باید متفاوت باشند.']);
        }
        $this->assertPositiveQuantity($quantity);
        $this->assertMovement($tenantId, $workspaceId, $productId, $fromWarehouseId, $outMovementId, '-'.$quantity, $sourceType, $sourceId);
        $this->assertMovement($tenantId, $workspaceId, $productId, $toWarehouseId, $inMovementId, $quantity, $sourceType, $sourceId);

        $units = DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $fromWarehouseId)
            ->where('tracking_mode', $mode)
            ->where('remaining_quantity', '>', 0)
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_on')
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $available = '0.0000';
        foreach ($units as $unit) {
            $available = Decimal::add($available, (string) $unit->remaining_quantity);
        }
        if (Decimal::compare($available, $quantity) < 0) {
            throw ValidationException::withMessages([
                'quantity' => 'بچ/سریال کافی برای انتقال از انبار مبدأ وجود ندارد.',
            ]);
        }

        $remaining = $quantity;
        foreach ($units as $unit) {
            if (Decimal::compare($remaining, '0') <= 0) {
                break;
            }

            $take = Decimal::compare((string) $unit->remaining_quantity, $remaining) <= 0
                ? (string) $unit->remaining_quantity
                : $remaining;
            $destinationUnitId = (int) $unit->id;

            if ($mode === 'serial') {
                if (Decimal::compare($take, '1.0000') !== 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'انتقال کالای سریالی فقط برای تعداد صحیح شماره‌سریال انجام می‌شود.',
                    ]);
                }
                DB::table('operations_inventory_traceability_units')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $unit->id)
                    ->update(['warehouse_id' => $toWarehouseId, 'updated_at' => now()]);
            } elseif (Decimal::compare($take, (string) $unit->remaining_quantity) === 0) {
                DB::table('operations_inventory_traceability_units')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $unit->id)
                    ->update(['warehouse_id' => $toWarehouseId, 'updated_at' => now()]);
            } else {
                $newSourceRemaining = Decimal::subtract((string) $unit->remaining_quantity, $take);
                DB::table('operations_inventory_traceability_units')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $unit->id)
                    ->update(['remaining_quantity' => $newSourceRemaining, 'updated_at' => now()]);
                $destinationUnitId = $this->insertUnit(
                    $tenantId,
                    $workspaceId,
                    $productId,
                    $toWarehouseId,
                    'lot',
                    $unit->lot_number,
                    null,
                    $unit->expires_on,
                    $take,
                    (int) $unit->id,
                    $sourceType,
                    $sourceId,
                    $sourceItemId,
                    $actor,
                );
            }

            $this->event(
                $tenantId, $workspaceId, (int) $unit->id, $outMovementId, 'transfer_out',
                $take, $fromWarehouseId, $toWarehouseId, $sourceType, $sourceId, $sourceItemId, null, $actor,
            );
            $this->event(
                $tenantId, $workspaceId, $destinationUnitId, $inMovementId, 'transfer_in',
                $take, $fromWarehouseId, $toWarehouseId, $sourceType, $sourceId, $sourceItemId, null, $actor,
            );
            $remaining = Decimal::subtract($remaining, $take);
        }

        if (Decimal::compare($remaining, '0') > 0) {
            throw ValidationException::withMessages([
                'quantity' => 'تطبیق مقدار بچ/سریال انتقال‌یافته با سند موجودی کامل نشد.',
            ]);
        }
    }


    /**
     * Restore the exact lot/serial allocations from an earlier outbound movement.
     * Used only when a source manufacturing issue is reversed atomically.
     */
    public function restoreMovementConsumption(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        int $originalMovementId,
        int $reversalMovementId,
        string $quantity,
        User $actor,
        string $originalEventType,
        string $reversalEventType,
        string $sourceType,
        int $sourceId,
        ?int $sourceItemId,
        string $reversalReferenceType,
        int $reversalReferenceId,
    ): void {
        $product = $this->product($tenantId, $workspaceId, $productId);
        $mode = (string) ($product->tracking_mode ?? 'none');
        if ($mode === 'none') {
            return;
        }

        $this->assertPositiveQuantity($quantity);
        $this->assertMovement(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
            $reversalMovementId,
            $quantity,
            $reversalReferenceType,
            $reversalReferenceId,
        );

        $originalMovement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('id', $originalMovementId)
            ->lockForUpdate()
            ->first(['id', 'quantity']);

        if (! $originalMovement || Decimal::compare((string) $originalMovement->quantity, '-'.$quantity) !== 0) {
            throw ValidationException::withMessages([
                'inventory_movement_id' => 'حرکت خروج اصلی با مقدار برگشت تطبیق ندارد.',
            ]);
        }

        if ($mode === 'serial' && Decimal::compare($quantity, (string) ((int) $quantity)) !== 0) {
            throw ValidationException::withMessages([
                'quantity' => 'برگشت مواد سریالی باید شامل تعداد صحیح شماره‌سریال‌ها باشد.',
            ]);
        }

        $originalEvents = DB::table('operations_inventory_traceability_events')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('inventory_movement_id', $originalMovementId)
            ->where('event_type', $originalEventType)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remainingToRestore = $quantity;
        foreach ($originalEvents as $originalEvent) {
            if (Decimal::compare($remainingToRestore, '0') <= 0) {
                break;
            }

            $reversedEvents = DB::table('operations_inventory_traceability_events')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('reverses_event_id', $originalEvent->id)
                ->where('event_type', $reversalEventType)
                ->lockForUpdate()
                ->get(['quantity']);

            $alreadyRestored = '0.0000';
            foreach ($reversedEvents as $reversedEvent) {
                $alreadyRestored = Decimal::add($alreadyRestored, (string) $reversedEvent->quantity);
            }

            $availableFromEvent = Decimal::subtract((string) $originalEvent->quantity, $alreadyRestored);
            if (Decimal::compare($availableFromEvent, '0') <= 0) {
                continue;
            }

            $take = Decimal::compare($availableFromEvent, $remainingToRestore) <= 0
                ? $availableFromEvent
                : $remainingToRestore;

            $unit = DB::table('operations_inventory_traceability_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $productId)
                ->where('id', $originalEvent->traceability_unit_id)
                ->lockForUpdate()
                ->first();

            if (! $unit) {
                throw ValidationException::withMessages([
                    'quantity' => 'شناسه بچ/سریال مصرف‌شده در سند اصلی پیدا نشد.',
                ]);
            }

            $targetUnitId = (int) $unit->id;
            if ($mode === 'serial') {
                if (Decimal::compare((string) $unit->remaining_quantity, '0') !== 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'شماره‌سریال مصرف‌شده اکنون در موجودی آزاد دیگری قرار دارد و قابل بازگردانی نیست.',
                    ]);
                }

                DB::table('operations_inventory_traceability_units')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $unit->id)
                    ->update([
                        'warehouse_id' => $warehouseId,
                        'remaining_quantity' => $take,
                        'updated_at' => now(),
                    ]);
            } elseif ((int) $unit->warehouse_id === $warehouseId) {
                $nextRemaining = Decimal::add((string) $unit->remaining_quantity, $take);
                if (Decimal::compare($nextRemaining, (string) $unit->received_quantity) > 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'مقدار برگشت از موجودی اولیه همان بچ بیشتر است.',
                    ]);
                }

                DB::table('operations_inventory_traceability_units')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $unit->id)
                    ->update(['remaining_quantity' => $nextRemaining, 'updated_at' => now()]);
            } else {
                $targetUnitId = $this->insertUnit(
                    $tenantId,
                    $workspaceId,
                    $productId,
                    $warehouseId,
                    'lot',
                    $unit->lot_number,
                    null,
                    $unit->expires_on,
                    $take,
                    (int) $unit->id,
                    $sourceType,
                    $sourceId,
                    $sourceItemId,
                    $actor,
                );
            }

            $this->event(
                $tenantId,
                $workspaceId,
                $targetUnitId,
                $reversalMovementId,
                $reversalEventType,
                $take,
                null,
                $warehouseId,
                $sourceType,
                $sourceId,
                $sourceItemId,
                (int) $originalEvent->id,
                $actor,
            );
            $remainingToRestore = Decimal::subtract($remainingToRestore, $take);
        }

        if (Decimal::compare($remainingToRestore, '0') > 0) {
            throw ValidationException::withMessages([
                'quantity' => 'مقدار برگشت از مقدار رهگیری‌شده در حرکت اصلی بیشتر است.',
            ]);
        }
    }

    /**
     * Ensure traceability is attached to the exact, already-posted stock movement.
     * Quantities are compared as decimals; no floating-point conversion is used.
     */
    private function assertMovement(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        int $movementId,
        string $expectedQuantity,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): void {
        $movement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('id', $movementId)
            ->lockForUpdate()
            ->first(['id', 'quantity', 'reference_type', 'reference_id']);

        if (
            ! $movement
            || Decimal::compare((string) $movement->quantity, $expectedQuantity) !== 0
            || ($referenceType !== null && (string) $movement->reference_type !== $referenceType)
            || ($referenceId !== null && (int) $movement->reference_id !== $referenceId)
        ) {
            throw ValidationException::withMessages([
                'inventory_movement_id' => 'رویداد رهگیری باید به حرکت موجودی متناظر با همین کالا، انبار، مقدار و سند متصل باشد.',
            ]);
        }
    }

    private function insertUnit(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        string $mode,
        ?string $lotNumber,
        ?string $serialNumber,
        ?string $expiresOn,
        string $quantity,
        ?int $originUnitId,
        string $sourceType,
        ?int $sourceId,
        ?int $sourceItemId,
        User $actor,
    ): int {
        return (int) DB::table('operations_inventory_traceability_units')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'tracking_mode' => $mode,
            'lot_number' => $lotNumber,
            'serial_number' => $serialNumber,
            'expires_on' => $expiresOn,
            'received_quantity' => $quantity,
            'remaining_quantity' => $quantity,
            'origin_unit_id' => $originUnitId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_item_id' => $sourceItemId,
            'created_by' => $actor->getKey(),
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function event(
        int $tenantId,
        int $workspaceId,
        int $unitId,
        int $movementId,
        string $eventType,
        string $quantity,
        ?int $fromWarehouseId,
        ?int $toWarehouseId,
        ?string $sourceType,
        ?int $sourceId,
        ?int $sourceItemId,
        ?int $reversesEventId,
        User $actor,
    ): void {
        $key = hash('sha256', implode(':', [
            'inventory-trace',
            $movementId,
            $eventType,
            $unitId,
            $reversesEventId ?? 0,
        ]));
        DB::table('operations_inventory_traceability_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'traceability_unit_id' => $unitId,
            'inventory_movement_id' => $movementId,
            'event_type' => $eventType,
            'quantity' => $quantity,
            'from_warehouse_id' => $fromWarehouseId,
            'to_warehouse_id' => $toWarehouseId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_item_id' => $sourceItemId,
            'reverses_event_id' => $reversesEventId,
            'idempotency_key' => $key,
            'created_by' => $actor->getKey(),
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }

    private function product(int $tenantId, int $workspaceId, int $productId): object
    {
        $product = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $productId)
            ->lockForUpdate()
            ->first(['id', 'type', 'track_inventory', 'tracking_mode', 'requires_expiry_date']);

        if (! $product || $product->type !== 'product' || ! $product->track_inventory) {
            throw ValidationException::withMessages([
                'product_id' => 'کالای رهگیری‌شده معتبر و دارای کنترل موجودی نیست.',
            ]);
        }

        return $product;
    }

    private function expiry(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $raw = trim((string) $value);
        if (
            preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $raw) !== 1
            || ! checkdate((int) substr($raw, 5, 2), (int) substr($raw, 8, 2), (int) substr($raw, 0, 4))
        ) {
            throw ValidationException::withMessages([
                'expires_on' => 'تاریخ انقضا باید یک تاریخ معتبر با قالب YYYY-MM-DD باشد.',
            ]);
        }

        return $raw;
    }

    private function assertPositiveQuantity(string $quantity): void
    {
        if (Decimal::compare($quantity, '0') <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'مقدار رهگیری باید بزرگ‌تر از صفر باشد.',
            ]);
        }
    }

    private function rejectUnexpectedTraceInput(array $input): void
    {
        if (
            trim((string) ($input['lot_number'] ?? '')) !== ''
            || trim((string) ($input['expires_on'] ?? '')) !== ''
            || (is_array($input['serial_numbers'] ?? null) && $input['serial_numbers'] !== [])
        ) {
            throw ValidationException::withMessages([
                'tracking_mode' => 'برای این کالا رهگیری بچ/سریال فعال نیست؛ اطلاعات رهگیری را حذف کنید یا شیوه رهگیری را تنظیم کنید.',
            ]);
        }
    }
}
