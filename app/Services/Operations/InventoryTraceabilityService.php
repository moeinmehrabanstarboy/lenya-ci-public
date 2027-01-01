<?php

namespace App\Services\Operations;

use App\Models\User;
use App\Support\Operations\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        $serialInput = $selection['serial_numbers'] ?? [];

        if (! is_array($serialInput)) {
            throw ValidationException::withMessages([
                'serial_numbers' => 'فهرست شماره‌سریال‌ها معتبر نیست.',
            ]);
        }

        $serialNumbers = [];
        foreach ($serialInput as $serial) {
            if (! is_string($serial)) {
                throw ValidationException::withMessages([
                    'serial_numbers' => 'شماره‌سریال باید متن معتبر باشد.',
                ]);
            }

            $serial = trim($serial);
            if ($serial === '' || mb_strlen($serial) > 20 || in_array($serial, $serialNumbers, true)) {
                throw ValidationException::withMessages([
                    'serial_numbers' => 'شماره‌سریال‌ها باید غیرخالی، یکتا و حداکثر ۲۰ نویسه باشند.',
                ]);
            }
            $serialNumbers[] = $serial;
        }

        if ($mode === 'none') {
            if ($lotNumber !== '' || $serialNumbers !== []) {
                throw ValidationException::withMessages([
                    'items' => 'برای کالای بدون رهگیری نباید بچ یا شماره‌سریال انتخاب شود.',
                ]);
            }

            return [];
        }

        if (! in_array($mode, ['lot', 'serial'], true)) {
            throw ValidationException::withMessages([
                'items' => 'نوع رهگیری محصول برای رزرو مستقل معتبر نیست.',
            ]);
        }

        $this->assertPositiveQuantity($quantity);

        if ($mode === 'lot') {
            if ($serialNumbers !== []) {
                throw ValidationException::withMessages([
                    'serial_numbers' => 'برای کالای بچ‌محور شماره‌سریال ثبت نمی‌شود.',
                ]);
            }
            if (mb_strlen($lotNumber) > 160) {
                throw ValidationException::withMessages([
                    'lot_number' => 'شماره بچ/لات حداکثر می‌تواند ۱۶۰ نویسه باشد.',
                ]);
            }
        } else {
            if ($lotNumber !== '') {
                throw ValidationException::withMessages([
                    'lot_number' => 'برای کالای سریالی شماره بچ انتخاب نمی‌شود.',
                ]);
            }
            if (Decimal::compare($quantity, (string) ((int) $quantity)) !== 0
                || Decimal::compare($quantity, '500.0000') > 0
                || count($serialNumbers) !== (int) $quantity
                || $serialNumbers === []) {
                throw ValidationException::withMessages([
                    'serial_numbers' => 'برای هر واحد سریالی دقیقاً یک شماره‌سریال یکتا و معتبر وارد کنید.',
                ]);
            }
        }

        $balances = $this->traceabilityBalances(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
        );
        if ($balances === []) {
            throw ValidationException::withMessages([
                'stock' => 'برای این کالا در انبار، موجودی بچ/سریال قابل رزرو ثبت نشده است.',
            ]);
        }

        $unitIds = array_values(array_unique(array_map(
            static fn (object $unit): int => (int) $unit->id,
            $balances,
        )));
        sort($unitIds, SORT_NUMERIC);

        // Lock immutable unit identities in a stable order before reading their
        // movement-derived balances and currently reserved quantities.
        DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->whereIn('id', $unitIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);

        $balances = $this->traceabilityBalances(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
        );

        $currentYear = (int) gmdate('Y');
        $today = gmdate('Ymd');
        $expiryKeys = [];
        $eligible = [];

        foreach ($balances as $unit) {
            if ($unit->kind !== $mode || Decimal::compare((string) $unit->system_quantity, '0') <= 0) {
                continue;
            }

            $expiryKey = '99999999';
            if (is_string($unit->expiry_ai) && $unit->expiry_ai !== '') {
                try {
                    $expiryKey = BarcodeValue::gs1DateSortKey($unit->expiry_ai, $currentYear);
                } catch (\Throwable) {
                    throw ValidationException::withMessages([
                        'stock' => 'تاریخ انقضای یکی از شناسه‌های موجودی معتبر نیست؛ رزرو تا رفع مغایرت متوقف شد.',
                    ]);
                }

                if ($expiryKey < $today) {
                    continue;
                }
            }

            $unitId = (int) $unit->id;
            $expiryKeys[$unitId] = $expiryKey;
            $eligible[] = $unit;
        }

        if ($mode === 'serial') {
            $byIdentifier = [];
            foreach ($eligible as $unit) {
                $byIdentifier[(string) $unit->identifier] = $unit;
            }

            $requestedUnits = [];
            foreach ($serialNumbers as $serial) {
                $unit = $byIdentifier[$serial] ?? null;
                if (! $unit) {
                    throw ValidationException::withMessages([
                        'serial_numbers' => 'یکی از شماره‌سریال‌ها در این انبار موجود یا قابل تخصیص نیست.',
                    ]);
                }
                $requestedUnits[] = $unit;
            }

            $reserved = $this->reservedQuantitiesForUnits(
                $tenantId,
                $workspaceId,
                array_map(static fn (object $unit): int => (int) $unit->id, $requestedUnits),
            );
            $allocations = [];

            foreach ($requestedUnits as $unit) {
                $unitId = (int) $unit->id;
                $systemQuantity = Decimal::add((string) $unit->system_quantity, '0');
                $available = Decimal::subtract(
                    $systemQuantity,
                    (string) ($reserved[$unitId] ?? '0.0000'),
                );

                if (Decimal::compare($systemQuantity, '1.0000') !== 0
                    || Decimal::compare($available, '1.0000') !== 0) {
                    throw ValidationException::withMessages([
                        'serial_numbers' => 'یکی از شماره‌سریال‌ها قبلاً رزرو شده یا موجودی آزاد کامل ندارد.',
                    ]);
                }

                $allocations[] = [
                    'unit_id' => $unitId,
                    'quantity' => '1.0000',
                ];
            }

            return $allocations;
        }

        if ($lotNumber !== '') {
            $eligible = array_values(array_filter(
                $eligible,
                static fn (object $unit): bool =>
                    (string) $unit->identifier === $lotNumber
                    || (string) ($unit->lot_code ?? '') === $lotNumber,
            ));
        }

        usort(
            $eligible,
            static fn (object $left, object $right): int =>
                strcmp($expiryKeys[(int) $left->id], $expiryKeys[(int) $right->id])
                ?: ((int) $left->id <=> (int) $right->id),
        );

        $eligibleIds = array_map(static fn (object $unit): int => (int) $unit->id, $eligible);
        $reserved = $this->reservedQuantitiesForUnits($tenantId, $workspaceId, $eligibleIds);
        $remaining = Decimal::add($quantity, '0');
        $allocations = [];

        foreach ($eligible as $unit) {
            if (Decimal::compare($remaining, '0') <= 0) {
                break;
            }

            $unitId = (int) $unit->id;
            $available = Decimal::subtract(
                Decimal::add((string) $unit->system_quantity, '0'),
                (string) ($reserved[$unitId] ?? '0.0000'),
            );
            if (Decimal::compare($available, '0') <= 0) {
                continue;
            }

            $take = Decimal::compare($available, $remaining) <= 0
                ? $available
                : $remaining;
            $allocations[] = [
                'unit_id' => $unitId,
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
        $reservationId = isset($filters['reservation_id']) ? (int) $filters['reservation_id'] : null;
        $referenceType = isset($filters['movement_reference_type'])
            ? (string) $filters['movement_reference_type']
            : null;
        $referenceId = isset($filters['movement_reference_id'])
            ? (int) $filters['movement_reference_id']
            : null;

        $this->assertMovement(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
            $movementId,
            '-'.$quantity,
            $referenceType,
            $referenceId,
        );

        $hasExplicitAllocations = array_key_exists('traceability_allocations', $filters);
        if ($reservationId !== null && ! $hasExplicitAllocations) {
            throw ValidationException::withMessages([
                'reservation' => 'مصرف رزرو بدون تخصیص تغییرناپذیر بچ/سریال مجاز نیست.',
            ]);
        }

        if (! $hasExplicitAllocations) {
            $expectedType = match ($eventType) {
                'sale_out' => 'sale',
                'manufacturing_consumption' => 'manufacturing_consumption',
                'restaurant_consumption' => 'restaurant_consumption',
                'purchase_return_out' => 'purchase_return',
                default => null,
            };

            if ($expectedType === null) {
                if ($this->hasProductTraceabilityHistory($tenantId, $workspaceId, $productId)) {
                    throw ValidationException::withMessages([
                        'reservation' => 'گردش خروجی کالای ردیابی‌شده باید با تخصیص مشخص بچ/سریال ثبت شود.',
                    ]);
                }

                return [];
            }

            $this->allocateOutboundMovementByFefo(
                $tenantId,
                $workspaceId,
                $productId,
                $warehouseId,
                $movementId,
                $actor,
                $expectedType,
            );

            return DB::table('operations_inventory_movement_traceability')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('movement_id', $movementId)
                ->orderBy('id')
                ->get(['traceability_unit_id', 'quantity'])
                ->map(static fn (object $row): array => [
                    'unit_id' => (int) $row->traceability_unit_id,
                    'quantity' => Decimal::add((string) $row->quantity, '0'),
                ])
                ->all();
        }

        $rawAllocations = $filters['traceability_allocations'];
        if (! is_array($rawAllocations) || $rawAllocations === [] || count($rawAllocations) > 500) {
            throw ValidationException::withMessages([
                'reservation' => 'تخصیص بچ/سریال برای مصرف معتبر نیست.',
            ]);
        }

        $requested = [];
        $requestedTotal = '0.0000';
        foreach ($rawAllocations as $allocation) {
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
                || isset($requested[$unitId])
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

            $requested[$unitId] = $allocationQuantity;
            $requestedTotal = Decimal::add($requestedTotal, $allocationQuantity);
        }

        if (Decimal::compare($requestedTotal, $quantity) !== 0) {
            throw ValidationException::withMessages([
                'reservation' => 'مجموع تخصیص‌های رهگیری با مقدار رزرو یکسان نیست.',
            ]);
        }

        if ($reservationId !== null) {
            $storedAllocations = DB::table('operations_stock_reservation_traceability_allocations')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('reservation_id', $reservationId)
                ->get(['traceability_unit_id', 'quantity'])
                ->mapWithKeys(static fn (object $row): array => [
                    (int) $row->traceability_unit_id => Decimal::add((string) $row->quantity, '0'),
                ])
                ->all();

            if (count($storedAllocations) !== count($requested)) {
                throw ValidationException::withMessages([
                    'reservation' => 'تخصیص رهگیری با سوابق تغییرناپذیر رزرو تطبیق ندارد.',
                ]);
            }

            foreach ($requested as $unitId => $allocationQuantity) {
                if (! isset($storedAllocations[$unitId])
                    || Decimal::compare($storedAllocations[$unitId], $allocationQuantity) !== 0) {
                    throw ValidationException::withMessages([
                        'reservation' => 'مقدار یا شناسه یکی از تخصیص‌های رهگیری با سوابق رزرو تطبیق ندارد.',
                    ]);
                }
            }
        }

        $existing = DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('movement_id', $movementId)
            ->get(['traceability_unit_id', 'quantity'])
            ->mapWithKeys(static fn (object $row): array => [
                (int) $row->traceability_unit_id => Decimal::add((string) $row->quantity, '0'),
            ])
            ->all();

        if ($existing !== []) {
            if (count($existing) !== count($requested)) {
                throw ValidationException::withMessages([
                    'reservation' => 'تخصیص رهگیری این گردش قبلاً با داده متفاوت ثبت شده است.',
                ]);
            }
            foreach ($requested as $unitId => $allocationQuantity) {
                if (! isset($existing[$unitId])
                    || Decimal::compare($existing[$unitId], $allocationQuantity) !== 0) {
                    throw ValidationException::withMessages([
                        'reservation' => 'تخصیص رهگیری این گردش قبلاً با داده متفاوت ثبت شده است.',
                    ]);
                }
            }

            return array_map(
                static fn (int $unitId, string $value): array => ['unit_id' => $unitId, 'quantity' => $value],
                array_keys($existing),
                array_values($existing),
            );
        }

        $balances = $this->traceabilityBalances($tenantId, $workspaceId, $productId, $warehouseId);
        $byId = [];
        foreach ($balances as $unit) {
            $byId[(int) $unit->id] = $unit;
        }

        $unitIds = array_keys($requested);
        sort($unitIds, SORT_NUMERIC);
        DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->whereIn('id', $unitIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);

        $balances = $this->traceabilityBalances($tenantId, $workspaceId, $productId, $warehouseId);
        $byId = [];
        foreach ($balances as $unit) {
            $byId[(int) $unit->id] = $unit;
        }

        $reserved = $this->reservedQuantitiesForUnits(
            $tenantId,
            $workspaceId,
            $unitIds,
            $reservationId,
        );

        foreach ($requested as $unitId => $allocationQuantity) {
            $unit = $byId[$unitId] ?? null;
            if (! $unit || $unit->kind !== $mode) {
                throw ValidationException::withMessages([
                    'reservation' => 'یکی از شناسه‌های رزروشده دیگر در انبار موجودی قابل ردیابی ندارد.',
                ]);
            }

            $available = Decimal::subtract(
                Decimal::add((string) $unit->system_quantity, '0'),
                (string) ($reserved[$unitId] ?? '0.0000'),
            );
            if (Decimal::compare($allocationQuantity, $available) > 0) {
                throw ValidationException::withMessages([
                    'reservation' => 'موجودی آزاد یکی از بچ‌ها یا شماره‌سریال‌های رزروشده تغییر کرده است.',
                ]);
            }

            if ($mode === 'serial'
                && (Decimal::compare((string) $unit->system_quantity, '1.0000') !== 0
                    || Decimal::compare($allocationQuantity, '1.0000') !== 0)) {
                throw ValidationException::withMessages([
                    'reservation' => 'مصرف شماره‌سریال فقط به‌صورت یک واحد کامل مجاز است.',
                ]);
            }
        }

        foreach ($requested as $unitId => $allocationQuantity) {
            DB::table('operations_inventory_movement_traceability')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'product_id' => $productId,
                'movement_id' => $movementId,
                'traceability_unit_id' => $unitId,
                'quantity' => $allocationQuantity,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
            ]);
        }

        return array_map(
            static fn (int $unitId, string $value): array => ['unit_id' => $unitId, 'quantity' => $value],
            array_keys($requested),
            array_values($requested),
        );
    }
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
    private const SUPPORTED_TRACEABILITY_AIS = [
        '01', '02', '03', '10', '11', '13', '15', '16', '17', '21',
    ];

    public function attachPurchaseReceipt(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $movementId,
        User $actor,
        array $scans,
    ): void {
        $this->attachInboundMovement(
            $tenantId,
            $workspaceId,
            $productId,
            $movementId,
            $actor,
            $scans,
            'purchase_receipt',
            'purchase_receipt',
            null,
        );
    }

    /**
     * Attach lot/serial identities to a WIP-backed finished-good receipt.
     *
     * @param  array<int, array{raw_value: string, quantity: string, format?: string|null}>  $scans
     */

    public function attachManufacturingOutput(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $movementId,
        int $productionOrderId,
        User $actor,
        array $scans,
    ): void {
        $this->attachInboundMovement(
            $tenantId,
            $workspaceId,
            $productId,
            $movementId,
            $actor,
            $scans,
            'manufacturing_output',
            'manufacturing_order',
            $productionOrderId,
        );
    }

    /**
     * Initialize a legacy aggregate-only balance from a full stocktake scan.
     *
     * The paired physical offset movement keeps the warehouse quantity
     * unchanged. This movement alone establishes the opening lot/serial ledger.
     *
     * @param  array<int, array{raw_value: string, quantity: string, format?: string|null}>  $scans
     */

    public function attachStocktakeOpeningMovement(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $movementId,
        int $stocktakeId,
        User $actor,
        array $scans,
    ): void {
        $this->attachInboundMovement(
            $tenantId,
            $workspaceId,
            $productId,
            $movementId,
            $actor,
            $scans,
            'stocktake_adjustment',
            'stocktake_traceability_opening',
            $stocktakeId,
            allowLegacyStocktakeOpening: true,
        );
    }

    /**
     * Attach validated identifiers to a scoped positive stock movement.
     *
     * @param  array<int, array{raw_value: string, quantity: string, format?: string|null}>  $scans
     */
    /**
     * Ensure an inbound movement does not introduce traced stock into an
     * aggregate-only physical pool. The movement has already changed the
     * balance; subtract it and reconcile the prior physical quantity with
     * the prior immutable lot/serial ledger.
     */

    private function assertInboundTraceabilityBaseline(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        string $incomingQuantity,
    ): void {
        $balance = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->first(['quantity']);

        if (! $balance) {
            $this->invalid('مانده فیزیکی انبار برای تطبیق ردیابی موجود نیست.');
        }

        $physicalBefore = Decimal::subtract(
            (string) $balance->quantity,
            $incomingQuantity,
        );
        $traceableBefore = '0.0000';
        foreach ($this->traceabilityBalances(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
        ) as $unit) {
            $traceableBefore = Decimal::add($traceableBefore, (string) $unit->system_quantity);
        }

        if (Decimal::compare($physicalBefore, $traceableBefore) !== 0) {
            $this->invalid('مانده قبلی انبار با مانده لات/سریال برابر نیست؛ ابتدا مغایرت موجودی قدیمی را به‌صورت کنترل‌شده رفع کنید.');
        }
    }

    private function attachInboundMovement(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $movementId,
        User $actor,
        array $scans,
        string $expectedMovementType,
        string $expectedReferenceType,
        ?int $expectedReferenceId,
        bool $allowLegacyStocktakeOpening = false,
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
            ->first(['id', 'type', 'quantity', 'warehouse_id', 'reference_type', 'reference_id']);

        if (! $movement
            || $movement->type !== $expectedMovementType
            || $movement->reference_type !== $expectedReferenceType
            || ($expectedReferenceId !== null && (int) $movement->reference_id !== $expectedReferenceId)
            || Decimal::compare((string) $movement->quantity, '0') <= 0) {
            $this->invalid('گردش ورود برای ثبت شناسه‌های ردیابی معتبر نیست.');
        }

        if ($allowLegacyStocktakeOpening) {
            $balance = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $productId)
                ->where('warehouse_id', $movement->warehouse_id)
                ->lockForUpdate()
                ->first(['quantity']);

            if (! $balance
                || $this->hasTraceabilityHistory(
                    $tenantId,
                    $workspaceId,
                    $productId,
                    (int) $movement->warehouse_id,
                )) {
                $this->invalid('موجودی افتتاحیه ردیابی فقط برای انبار قدیمیِ بدون سابقه بچ یا سریال مجاز است.');
            }

            $physicalBefore = Decimal::subtract(
                (string) $balance->quantity,
                (string) $movement->quantity,
            );
            if (Decimal::compare($physicalBefore, (string) $movement->quantity) !== 0) {
                $this->invalid('مقدار شمارش‌شده باید دقیقاً با موجودی فیزیکی قبل از آغاز ردیابی برابر باشد.');
            }
        } else {
            $this->assertInboundTraceabilityBaseline(
                $tenantId,
                $workspaceId,
                $productId,
                (int) $movement->warehouse_id,
                (string) $movement->quantity,
            );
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

        $historyKinds = $this->traceabilityHistoryKinds($tenantId, $workspaceId, $productId);
        if (count($historyKinds + $seenKinds) > 1) {
            $this->invalid('نوع ردیابی این کالا در تاریخچه لات/سریال مشخص شده است؛ تغییر آن یا ترکیب دو نوع در انبارهای مختلف مجاز نیست.');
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
     * Resolve user-scanned GS1 lot/serial identifiers to immutable inventory units
     * for a branch-transfer draft. No stock movement is written here.
     *
     * @param  array<int, array{raw_value:string, quantity:string, format?:string|null}>  $scans
     * @return array<int, array{traceability_unit_id:int, quantity:string}>
     */

    public function resolveBranchTransferAllocations(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $sourceWarehouseId,
        string $expectedQuantity,
        array $scans,
    ): array {
        if ($scans === []) {
            return [];
        }

        if (count($scans) > 100) {
            $this->invalid('برای هر قلم انتقال حداکثر ۱۰۰ شناسه ردیابی مجاز است.');
        }

        $allocations = [];
        $totalQuantity = '0.0000';
        $seenKinds = [];

        foreach ($scans as $scan) {
            if (! is_array($scan)
                || ! is_string($scan['raw_value'] ?? null)
                || ! is_scalar($scan['quantity'] ?? null)
                || (isset($scan['format']) && ! is_string($scan['format']))) {
                $this->invalid('ساختار شناسه ردیابی انتقال معتبر نیست.');
            }

            try {
                $rawValue = BarcodeValue::assertValid(
                    trim($scan['raw_value']),
                    isset($scan['format']) ? trim((string) $scan['format']) : null,
                );
                $attributes = BarcodeValue::parseGs1($rawValue);
            } catch (ValidationException) {
                $this->invalid('ساختار شناسه GS1 برای انتقال معتبر نیست.');
            }

            try {
                $quantity = Decimal::add(trim((string) $scan['quantity']), '0');
            } catch (\InvalidArgumentException) {
                $this->invalid('مقدار ردیابی انتقال باید عددی با حداکثر چهار رقم اعشار باشد.');
            }

            if (Decimal::compare($quantity, '0') <= 0) {
                $this->invalid('مقدار شناسه ردیابی انتقال باید بیشتر از صفر باشد.');
            }

            $unsupported = array_diff(
                array_keys($attributes),
                self::SUPPORTED_TRACEABILITY_AIS,
            );
            if ($unsupported !== []) {
                $this->invalid('این بارکد دارای داده GS1 پشتیبانی‌نشده برای انتقال است؛ هیچ داده‌ای حذف نشد.');
            }

            $gtin = $attributes['01'] ?? $attributes['02'] ?? $attributes['03'] ?? null;
            if (! is_string($gtin) || $gtin === '') {
                $this->invalid('شناسه بچ یا سریال باید همراه GTIN کالا اسکن شود.');
            }

            $this->assertProductOwnsGtin($tenantId, $workspaceId, $productId, $gtin);

            $serial = $attributes['21'] ?? null;
            $lot = $attributes['10'] ?? null;
            if (! is_string($serial) && ! is_string($lot)) {
                $this->invalid('برای انتقال ردیابی‌شده، AI 10 بچ یا AI 21 سریال لازم است.');
            }

            $kind = is_string($serial) ? 'serial' : 'lot';
            $identifier = is_string($serial) ? $serial : $lot;
            if ($kind === 'serial' && Decimal::compare($quantity, '1.0000') !== 0) {
                $this->invalid('هر سریال فقط یک واحد کالا را شناسایی می‌کند.');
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
                    $this->invalid('یک شماره سریال در اسکن‌های یک انتقال بیش از یک بار تکرار شده است.');
                }
                foreach ($metadata as $key => $value) {
                    if ($allocations[$identityKey][$key] !== $value) {
                        $this->invalid('اطلاعات یک بچ در اسکن‌های انتقال با هم سازگار نیست.');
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
            $this->invalid('در یک قلم انتقال، ترکیب بچ و سریال مستقل مجاز نیست.');
        }

        if (count($this->traceabilityHistoryKinds($tenantId, $workspaceId, $productId) + $seenKinds) > 1) {
            $this->invalid('نوع ردیابی این کالا با تاریخچه موجودی آن سازگار نیست.');
        }

        if (Decimal::compare($totalQuantity, $expectedQuantity) !== 0) {
            $this->invalid('جمع مقدار بچ‌ها یا سریال‌های اسکن‌شده باید دقیقاً با مقدار قلم انتقال برابر باشد.');
        }

        $availableUnits = collect($this->traceabilityBalances(
            $tenantId,
            $workspaceId,
            $productId,
            $sourceWarehouseId,
        ))->keyBy(static fn (object $unit): string => $unit->kind.':'.$unit->identifier_hash);

        $resolved = [];
        foreach ($allocations as $allocation) {
            $unit = $availableUnits->get($allocation['kind'].':'.$allocation['identifier_hash']);
            if (! $unit || (string) $unit->identifier !== $allocation['identifier']) {
                $this->invalid('بچ یا سریال اسکن‌شده در انبار مبدأ موجودی قابل انتقال ندارد.');
            }

            foreach ([
                'lot_code',
                'expiry_ai',
                'production_ai',
                'packaging_ai',
                'best_before_ai',
                'sell_by_ai',
            ] as $field) {
                $actual = $unit->{$field} === null ? null : (string) $unit->{$field};
                if ($actual !== $allocation[$field]) {
                    $this->invalid('اطلاعات بچ یا سریال اسکن‌شده با سابقه تغییرناپذیر موجودی یکسان نیست.');
                }
            }

            $availableQuantity = Decimal::add((string) $unit->system_quantity, '0');
            if (Decimal::compare($allocation['quantity'], $availableQuantity) > 0) {
                $this->invalid('مقدار بچ یا سریال انتخاب‌شده از موجودی آزاد انبار مبدأ بیشتر است.');
            }

            if ($allocation['kind'] === 'serial'
                && Decimal::compare($availableQuantity, '1.0000') !== 0) {
                $this->invalid('مانده سریال در انبار مبدأ با یک واحد کامل سازگار نیست.');
            }

            $resolved[] = [
                'traceability_unit_id' => (int) $unit->id,
                'quantity' => $allocation['quantity'],
            ];
        }

        usort(
            $resolved,
            static fn (array $left, array $right): int => $left['traceability_unit_id'] <=> $right['traceability_unit_id'],
        );

        return $resolved;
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
        array $selectedAllocations = [],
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
            $phase === 'ship' ? $selectedAllocations : [],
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
        array $selectedAllocations = [],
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

        $hasTraceabilityHistoryBeforeTransfer = $this->hasProductTraceabilityHistory(
            $tenantId,
            $workspaceId,
            $productId,
        );

        if ($hasTraceabilityHistoryBeforeTransfer) {
            $this->assertInboundTraceabilityBaseline(
                $tenantId,
                $workspaceId,
                $productId,
                $toWarehouseId,
                (string) $destinationMovement->quantity,
            );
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

            $hasTraceabilityHistory = $this->hasProductTraceabilityHistory(
                $tenantId,
                $workspaceId,
                $productId,
            );
            $shippedQuantity = '0.0000';
            foreach ($shippedAllocations as $allocation) {
                $shippedQuantity = Decimal::add($shippedQuantity, (string) $allocation->quantity);
            }
            if ($hasTraceabilityHistory
                && Decimal::compare($shippedQuantity, (string) $destinationMovement->quantity) !== 0) {
                $this->invalid('قلم انتقال بین‌شعبه‌ای با تاریخچه ردیابی باید به‌طور کامل با همان بچ‌ها/سریال‌ها منتقل شده باشد.');
            }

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

        if ($selectedAllocations !== []) {
            $availableById = $availableUnits->keyBy('traceability_unit_id');
            $seenUnitIds = [];
            foreach ($selectedAllocations as $selected) {
                if (! is_array($selected)
                    || ! is_numeric($selected['traceability_unit_id'] ?? null)
                    || ! is_scalar($selected['quantity'] ?? null)) {
                    $this->invalid('ساختار تخصیص بچ یا سریال ذخیره‌شده برای انتقال معتبر نیست.');
                }

                $unitId = (int) $selected['traceability_unit_id'];
                if ($unitId < 1 || isset($seenUnitIds[$unitId])) {
                    $this->invalid('یک شناسه ردیابی در یک قلم انتقال تکرار شده است.');
                }
                $seenUnitIds[$unitId] = true;

                try {
                    $allocationQuantity = Decimal::add(trim((string) $selected['quantity']), '0');
                } catch (\InvalidArgumentException) {
                    $this->invalid('مقدار تخصیص بچ یا سریال برای انتقال معتبر نیست.');
                }

                if (Decimal::compare($allocationQuantity, '0') <= 0) {
                    $this->invalid('مقدار تخصیص بچ یا سریال باید بیشتر از صفر باشد.');
                }

                $unit = $availableById->get($unitId);
                if (! $unit) {
                    $this->invalid('بچ یا سریال انتخاب‌شده دیگر در انبار مبدأ موجودی آزاد ندارد.');
                }

                $available = Decimal::add((string) $unit->available_quantity, '0');
                if (Decimal::compare($allocationQuantity, $available) > 0) {
                    $this->invalid('مقدار تخصیص از موجودی آزاد بچ انتخاب‌شده بیشتر است.');
                }

                if ($unit->kind === 'serial'
                    && (Decimal::compare($available, '1.0000') !== 0
                        || Decimal::compare($allocationQuantity, '1.0000') !== 0)) {
                    $this->invalid('انتقال سریال فقط به‌صورت یک واحد کامل مجاز است.');
                }

                $allocations[] = [
                    'traceability_unit_id' => $unitId,
                    'quantity' => $allocationQuantity,
                ];
                $remaining = Decimal::subtract($remaining, $allocationQuantity);
                if (Decimal::compare($remaining, '0') < 0) {
                    $this->invalid('جمع تخصیص‌های انتخاب‌شده از مقدار قلم انتقال بیشتر است.');
                }
            }

            if (Decimal::compare($remaining, '0') !== 0) {
                $this->invalid('جمع تخصیص‌های انتخاب‌شده باید دقیقاً با مقدار قلم انتقال برابر باشد.');
            }
        } else {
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
        }

        $hasTraceabilityHistory = $this->hasProductTraceabilityHistory(
            $tenantId,
            $workspaceId,
            $productId,
        );
        if ($hasTraceabilityHistory && Decimal::compare($remaining, '0') !== 0) {
            $this->invalid('انتقال بخشی از موجودی ردیابی‌شده یا ورود موجودی بدون بچ/سریال به انبار ردیابی‌شده مجاز نیست.');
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

    /**
     * @return array<int, object>
     */

    private function traceabilityBalances(
        int $tenantId,
        int $workspaceId,
        int $productId,
        ?int $warehouseId = null,
    ): array {
        $query = DB::table('operations_inventory_traceability_units as units')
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
            ->where('units.product_id', $productId);

        if ($warehouseId !== null) {
            $query->where('movements.warehouse_id', $warehouseId);
        }

        return $query
            ->groupBy(
                'units.id',
                'units.kind',
                'units.identifier',
                'units.identifier_hash',
                'units.lot_code',
                'units.expiry_ai',
                'units.production_ai',
                'units.packaging_ai',
                'units.best_before_ai',
                'units.sell_by_ai',
            )
            ->havingRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) > 0',
            )
            ->select([
                'units.id',
                'units.kind',
                'units.identifier',
                'units.identifier_hash',
                'units.lot_code',
                'units.expiry_ai',
                'units.production_ai',
                'units.packaging_ai',
                'units.best_before_ai',
                'units.sell_by_ai',
            ])
            ->selectRaw(
                'SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END) as system_quantity',
            )
            ->orderBy('units.id')
            ->get()
            ->all();
    }

    public function hasTraceableStock(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
    ): bool {
        return $this->traceabilityBalances(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
        ) !== [];
    }

    /**
     * Report whether immutable traceability entries have ever existed for
     * this product in this warehouse, including identities now fully consumed.
     */

    public function hasTraceabilityHistory(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
    ): bool {
        return DB::table('operations_inventory_movement_traceability as allocations')
            ->join('operations_inventory_movements as movements', function ($join): void {
                $join->on('movements.id', '=', 'allocations.movement_id')
                    ->on('movements.tenant_id', '=', 'allocations.tenant_id')
                    ->on('movements.workspace_id', '=', 'allocations.workspace_id')
                    ->on('movements.product_id', '=', 'allocations.product_id');
            })
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
            ->where('allocations.product_id', $productId)
            ->where('movements.warehouse_id', $warehouseId)
            ->exists();
    }

    /**
     * A product keeps one traceability identity model across its workspace
     * warehouses. Mixing lot and serial history between warehouses would make
     * transfers and reconciliations ambiguous.
     *
     * @return array<string, true>
     */

    private function traceabilityHistoryKinds(
        int $tenantId,
        int $workspaceId,
        int $productId,
    ): array {
        return DB::table('operations_inventory_traceability_units as units')
            ->join('operations_inventory_movement_traceability as allocations', function ($join): void {
                $join->on('allocations.traceability_unit_id', '=', 'units.id')
                    ->on('allocations.tenant_id', '=', 'units.tenant_id')
                    ->on('allocations.workspace_id', '=', 'units.workspace_id')
                    ->on('allocations.product_id', '=', 'units.product_id');
            })
            ->where('units.tenant_id', $tenantId)
            ->where('units.workspace_id', $workspaceId)
            ->where('units.product_id', $productId)
            ->distinct()
            ->pluck('units.kind')
            ->mapWithKeys(static fn (string $kind): array => [$kind => true])
            ->all();
    }

    /**
     * Whether this product has any immutable lot/serial history in its workspace,
     * regardless of warehouse. The product cannot silently fall back to
     * untracked inventory in a second warehouse once traceability is enabled.
     */

    public function hasProductTraceabilityHistory(
        int $tenantId,
        int $workspaceId,
        int $productId,
    ): bool {
        return $this->traceabilityHistoryKinds($tenantId, $workspaceId, $productId) !== [];
    }

    /**
     * Attach FEFO lot/serial allocations to an already-created outbound movement.
     *
     * The caller must pass the movement produced inside its current stock
     * transaction. If a product has traced stock, the full movement quantity
     * must be covered by traced units; mixed traced/untraced depletion is
     * rejected rather than leaving the lot ledger out of balance.
     */

    public function allocateOutboundMovementByFefo(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        int $movementId,
        User $actor,
        string $expectedType,
    ): void {
        if (! in_array($expectedType, [
            'sale',
            'manufacturing_consumption',
            'restaurant_consumption',
            'purchase_return',
        ], true)) {
            $this->invalid('نوع گردش خروجی برای تخصیص ردیابی معتبر نیست.');
        }

        $movement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('id', $movementId)
            ->lockForUpdate()
            ->first(['id', 'type', 'quantity']);

        if (! $movement || $movement->type !== $expectedType
            || Decimal::compare((string) $movement->quantity, '0') >= 0) {
            $this->invalid('گردش خروجی برای تخصیص بچ یا سریال معتبر نیست.');
        }

        if (DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('movement_id', $movementId)
            ->exists()) {
            $this->invalid('ردیابی این گردش خروجی قبلاً ثبت شده است.');
        }

        $availableUnits = $this->traceabilityBalances(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
        );

        if ($availableUnits === []) {
            if ($this->hasProductTraceabilityHistory($tenantId, $workspaceId, $productId)) {
                $this->invalid('این انبار سابقه بچ/سریال دارد اما موجودی ردیابی‌شده آزاد ندارد؛ خروج از موجودی بدون ردیابی مجاز نیست.');
            }

            return;
        }

        $unitIds = array_values(array_unique(array_map(
            static fn (object $unit): int => (int) $unit->id,
            $availableUnits,
        )));
        sort($unitIds, SORT_NUMERIC);

        DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->whereIn('id', $unitIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);

        $availableUnits = $this->traceabilityBalances(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
        );
        $reservedByUnit = $this->reservedQuantitiesForUnits(
            $tenantId,
            $workspaceId,
            array_map(static fn (object $unit): int => (int) $unit->id, $availableUnits),
        );
        foreach ($availableUnits as $unit) {
            $unit->free_quantity = Decimal::subtract(
                Decimal::add((string) $unit->system_quantity, '0'),
                (string) ($reservedByUnit[(int) $unit->id] ?? '0.0000'),
            );
        }

        $currentYear = (int) gmdate('Y');
        $today = gmdate('Ymd');
        $availableUnits = array_values(array_filter(
            $availableUnits,
            function (object $unit) use ($expectedType, $currentYear, $today): bool {
                if (Decimal::compare((string) $unit->free_quantity, '0') <= 0) {
                    return false;
                }

                $dateFields = ['expiry_ai'];
                if ($expectedType === 'sale') {
                    $dateFields[] = 'sell_by_ai';
                }

                foreach ($dateFields as $field) {
                    $encoded = $unit->{$field};
                    if (! is_string($encoded) || $encoded === '') {
                        continue;
                    }

                    try {
                        $dateKey = BarcodeValue::gs1DateSortKey($encoded, $currentYear);
                    } catch (\Throwable) {
                        $this->invalid('تاریخ انقضای یکی از بچ‌های موجودی معتبر نیست؛ تا رفع مغایرت، خروج خودکار متوقف شد.');
                    }

                    if ($dateKey < $today) {
                        return false;
                    }
                }

                return true;
            },
        ));

        if ($availableUnits === []) {
            if ($this->hasProductTraceabilityHistory($tenantId, $workspaceId, $productId)) {
                $this->invalid(
                    $expectedType === 'sale'
                        ? 'موجودی قابل فروش فقط شامل بچ‌های منقضی یا گذشته از تاریخ Sell-By است.'
                        : 'موجودی قابل مصرف فقط شامل بچ‌های منقضی است.',
                );
            }

            return;
        }

        usort($availableUnits, static function (object $left, object $right) use ($currentYear): int {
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
                        // Invalid historical metadata sorts after valid dates.
                    }
                }

                return $keys === [] ? '99999999' : min($keys);
            };

            $dateComparison = strcmp($dateKey($left), $dateKey($right));
            return $dateComparison !== 0
                ? $dateComparison
                : ((int) $left->id <=> (int) $right->id);
        });

        $remaining = substr((string) $movement->quantity, 1);
        $allocations = [];

        foreach ($availableUnits as $unit) {
            if (Decimal::compare($remaining, '0') <= 0) {
                break;
            }

            $available = Decimal::add((string) $unit->free_quantity, '0');
            if (Decimal::compare($available, '0') <= 0) {
                continue;
            }

            if ($unit->kind === 'serial') {
                if (Decimal::compare($available, '1.0000') !== 0) {
                    $this->invalid('مانده شماره سریال با گردش‌های قبلی سازگار نیست.');
                }
                if (Decimal::compare($remaining, '1.0000') < 0) {
                    $this->invalid('خروج بخشی از یک واحد دارای شماره سریال مجاز نیست.');
                }
                $allocationQuantity = '1.0000';
            } else {
                $allocationQuantity = Decimal::compare($available, $remaining) <= 0
                    ? $available
                    : $remaining;
            }

            $allocations[] = [
                'traceability_unit_id' => (int) $unit->id,
                'quantity' => $allocationQuantity,
            ];
            $remaining = Decimal::subtract($remaining, $allocationQuantity);
        }

        if (Decimal::compare($remaining, '0') !== 0) {
            $this->invalid('موجودی دارای بچ یا سریال برای پوشش کامل خروج کافی نیست؛ موجودی بدون ردیابی را نمی‌توان با آن مخلوط کرد.');
        }

        foreach ($allocations as $allocation) {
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

    /**
     * Mirror an immutable outbound allocation set onto its exact positive reversal.
     * Material-issue reversals are full reversals, so their original allocations
     * must be restored verbatim instead of selecting newly available FEFO stock.
     */
    /**
     * Restore the exact finished-good lot/serial identities for a partial
     * manufacturing output reversal. Earlier reversals are subtracted per
     * identity; the next reversal consumes the remaining output lots by FEFO.
     */

    public function restoreManufacturingOutputReversal(
        int $tenantId,
        int $workspaceId,
        int $outputId,
        int $originalMovementId,
        int $reversalMovementId,
        User $actor,
    ): void {
        $output = DB::table('manufacturing_production_outputs')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $outputId)
            ->lockForUpdate()
            ->first(['id', 'production_order_id', 'product_id', 'warehouse_id', 'quantity', 'inventory_movement_id']);

        if (! $output || (int) $output->inventory_movement_id !== $originalMovementId) {
            $this->invalid('رسید تولید برای بازیابی شناسه‌های بچ/سریال معتبر نیست.');
        }

        $original = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $output->product_id)
            ->where('warehouse_id', $output->warehouse_id)
            ->where('id', $originalMovementId)
            ->lockForUpdate()
            ->first(['id', 'type', 'quantity', 'reference_type', 'reference_id']);

        $reversal = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $output->product_id)
            ->where('warehouse_id', $output->warehouse_id)
            ->where('id', $reversalMovementId)
            ->lockForUpdate()
            ->first(['id', 'type', 'quantity', 'reference_type', 'reference_id']);

        if (! $original
            || $original->type !== 'manufacturing_output'
            || $original->reference_type !== 'manufacturing_order'
            || (int) $original->reference_id !== (int) $output->production_order_id
            || Decimal::compare((string) $original->quantity, (string) $output->quantity) !== 0
            || ! $reversal
            || $reversal->type !== 'manufacturing_output_reversal'
            || $reversal->reference_type !== 'manufacturing_output_reversal'
            || (int) $reversal->reference_id !== $outputId
            || Decimal::compare((string) $reversal->quantity, '0') >= 0) {
            $this->invalid('گردش تولید و برگشت برای بازیابی دقیق ردیابی بچ یا سریال سازگار نیستند.');
        }

        $originalAllocations = DB::table('operations_inventory_movement_traceability as allocations')
            ->join('operations_inventory_traceability_units as units', function ($join): void {
                $join->on('units.id', '=', 'allocations.traceability_unit_id')
                    ->on('units.tenant_id', '=', 'allocations.tenant_id')
                    ->on('units.workspace_id', '=', 'allocations.workspace_id')
                    ->on('units.product_id', '=', 'allocations.product_id');
            })
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
            ->where('allocations.product_id', $output->product_id)
            ->where('allocations.movement_id', $originalMovementId)
            ->orderBy('units.id')
            ->get([
                'allocations.traceability_unit_id',
                'allocations.quantity',
                'units.kind',
                'units.expiry_ai',
                'units.best_before_ai',
                'units.sell_by_ai',
            ]);

        $existingCurrent = DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $output->product_id)
            ->where('movement_id', $reversalMovementId)
            ->orderBy('traceability_unit_id')
            ->get(['traceability_unit_id', 'quantity']);

        if ($originalAllocations->isEmpty()) {
            if ($existingCurrent->isNotEmpty()) {
                $this->invalid('برگشت تولید دارای ردیابی است اما رسید اصلی شناسه ردیابی ندارد.');
            }
            if ($this->hasProductTraceabilityHistory(
                $tenantId,
                $workspaceId,
                (int) $output->product_id,
            )) {
                $this->invalid('رسید تولید بدون بچ/سریال در انباری با سابقه ردیابی است؛ برگشت خودکار مجاز نیست.');
            }

            return;
        }

        $originalTotal = '0.0000';
        foreach ($originalAllocations as $allocation) {
            $originalTotal = Decimal::add($originalTotal, (string) $allocation->quantity);
        }
        if (Decimal::compare($originalTotal, (string) $original->quantity) !== 0) {
            $this->invalid('تخصیص ردیابی رسید تولید کامل نیست؛ برگشت خودکار مجاز نیست.');
        }

        $priorMovementRows = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $output->product_id)
            ->where('warehouse_id', $output->warehouse_id)
            ->where('type', 'manufacturing_output_reversal')
            ->where('reference_type', 'manufacturing_output_reversal')
            ->where('reference_id', $outputId)
            ->where('id', '<', $reversalMovementId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'quantity']);

        $priorMovementIds = $priorMovementRows->pluck('id')->map(
            static fn ($id): int => (int) $id,
        )->all();
        $priorAllocations = [];
        if ($priorMovementIds !== []) {
            $priorAllocations = DB::table('operations_inventory_movement_traceability')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $output->product_id)
                ->whereIn('movement_id', $priorMovementIds)
                ->select('traceability_unit_id')
                ->selectRaw('SUM(quantity) as quantity')
                ->groupBy('traceability_unit_id')
                ->get()
                ->mapWithKeys(static fn (object $row): array => [
                    (string) $row->traceability_unit_id => Decimal::add((string) $row->quantity, '0'),
                ])
                ->all();
        }

        $priorReversedTotal = '0.0000';
        foreach ($priorMovementRows as $priorMovement) {
            if (Decimal::compare((string) $priorMovement->quantity, '0') >= 0) {
                $this->invalid('علامت گردش برگشت قبلی خروجی تولید معتبر نیست.');
            }
            $priorReversedTotal = Decimal::add(
                $priorReversedTotal,
                substr((string) $priorMovement->quantity, 1),
            );
        }

        $currentReversalQuantity = substr((string) $reversal->quantity, 1);
        $remainingOutputQuantity = Decimal::subtract(
            (string) $original->quantity,
            $priorReversedTotal,
        );
        if (Decimal::compare($currentReversalQuantity, $remainingOutputQuantity) > 0) {
            $this->invalid('مقدار برگشت جدید از خروجی ردیابی‌شده باقی‌مانده بیشتر است.');
        }

        $currentYear = (int) gmdate('Y');
        $availableUnits = $originalAllocations->map(function (object $row) use ($priorAllocations): object {
            $alreadyReversed = $priorAllocations[(string) $row->traceability_unit_id] ?? '0.0000';
            $available = Decimal::subtract((string) $row->quantity, $alreadyReversed);
            if (Decimal::compare($available, '0') < 0) {
                $this->invalid('جمع برگشت‌های قبلی از مقدار بچ یا سریال تولیدشده بیشتر است.');
            }

            $row->available_quantity = $available;

            return $row;
        })->filter(
            static fn (object $row): bool => Decimal::compare((string) $row->available_quantity, '0') > 0,
        )->all();

        usort(
            $availableUnits,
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
                            // Invalid historical dates sort after valid FEFO dates.
                        }
                    }

                    return $keys === [] ? '99999999' : min($keys);
                };

                $dateComparison = strcmp($dateKey($left), $dateKey($right));

                return $dateComparison !== 0
                    ? $dateComparison
                    : ((int) $left->traceability_unit_id <=> (int) $right->traceability_unit_id);
            },
        );

        $remaining = $currentReversalQuantity;
        $expected = [];
        foreach ($availableUnits as $unit) {
            if (Decimal::compare($remaining, '0') <= 0) {
                break;
            }

            $available = (string) $unit->available_quantity;
            if ($unit->kind === 'serial') {
                if (Decimal::compare($available, '1.0000') !== 0) {
                    $this->invalid('مانده سریال تولیدشده باید دقیقاً یک واحد باشد.');
                }
                if (Decimal::compare($remaining, '1.0000') < 0) {
                    $this->invalid('برگشت جزئی از یک شماره سریال مجاز نیست.');
                }
                $allocationQuantity = '1.0000';
            } elseif ($unit->kind === 'lot') {
                $allocationQuantity = Decimal::compare($available, $remaining) <= 0
                    ? $available
                    : $remaining;
            } else {
                $this->invalid('نوع شناسه ردیابی خروجی تولید معتبر نیست.');
            }

            $expected[] = [
                'traceability_unit_id' => (int) $unit->traceability_unit_id,
                'quantity' => $allocationQuantity,
            ];
            $remaining = Decimal::subtract($remaining, $allocationQuantity);
        }

        if (Decimal::compare($remaining, '0') !== 0) {
            $this->invalid('مقدار برگشت از موجودی بچ‌ها یا سریال‌های تولیدشده بیشتر است.');
        }

        if ($existingCurrent->isNotEmpty()) {
            // An idempotent retry validates the immutable allocation already
            // written for this movement. Re-running FEFO here can produce a
            // different plan after later reversals; never rewrite history.
            $originalById = $originalAllocations->keyBy(
                static fn (object $row): string => (string) $row->traceability_unit_id,
            );
            $currentTotal = '0.0000';
            $seenCurrent = [];

            foreach ($existingCurrent as $actual) {
                $unitId = (string) $actual->traceability_unit_id;
                $originalUnit = $originalById->get($unitId);
                $quantity = Decimal::add((string) $actual->quantity, '0');
                $alreadyReversed = $priorAllocations[$unitId] ?? '0.0000';

                if (! $originalUnit
                    || isset($seenCurrent[$unitId])
                    || Decimal::compare($quantity, '0') <= 0
                    || Decimal::compare(
                        Decimal::add($alreadyReversed, $quantity),
                        (string) $originalUnit->quantity,
                    ) > 0
                    || ($originalUnit->kind === 'serial' && Decimal::compare($quantity, '1.0000') !== 0)) {
                    $this->invalid('تخصیص تاریخی برگشت تولید با رسید اصلی یا برگشت‌های قبلی سازگار نیست.');
                }

                $seenCurrent[$unitId] = true;
                $currentTotal = Decimal::add($currentTotal, $quantity);
            }

            if (Decimal::compare($currentTotal, $currentReversalQuantity) !== 0) {
                $this->invalid('جمع تخصیص ردیابی برگشت با مقدار گردش برگشت تولید برابر نیست.');
            }

            return;
        }

        foreach ($expected as $allocation) {
            DB::table('operations_inventory_movement_traceability')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'product_id' => (int) $output->product_id,
                'movement_id' => $reversalMovementId,
                'traceability_unit_id' => $allocation['traceability_unit_id'],
                'quantity' => $allocation['quantity'],
                'created_by' => $actor->getKey(),
                'created_at' => now(),
            ]);
        }
    }

    public function mirrorReversalAllocations(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        int $originalMovementId,
        int $reversalMovementId,
        User $actor,
        string $originalType,
        string $reversalType,
        string $reversalReferenceType,
        int $reversalReferenceId,
    ): void {
        $allowedPairs = [
            'manufacturing_consumption' => 'manufacturing_consumption_reversal',
        ];
        if (($allowedPairs[$originalType] ?? null) !== $reversalType) {
            $this->invalid('نوع گردش‌های اصلی و برگشت برای بازیابی ردیابی معتبر نیست.');
        }

        $original = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('id', $originalMovementId)
            ->lockForUpdate()
            ->first(['id', 'type', 'quantity']);

        $reversal = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('id', $reversalMovementId)
            ->lockForUpdate()
            ->first(['id', 'type', 'quantity', 'reference_type', 'reference_id']);

        if (! $original || $original->type !== $originalType
            || Decimal::compare((string) $original->quantity, '0') >= 0
            || ! $reversal || $reversal->type !== $reversalType
            || Decimal::compare((string) $reversal->quantity, '0') <= 0
            || Decimal::compare(
                substr((string) $original->quantity, 1),
                (string) $reversal->quantity,
            ) !== 0
            || $reversal->reference_type !== $reversalReferenceType
            || (int) $reversal->reference_id !== $reversalReferenceId) {
            $this->invalid('گردش اصلی و برگشت برای بازیابی دقیق بچ و سریال سازگار نیستند.');
        }

        $originalAllocations = DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('movement_id', $originalMovementId)
            ->orderBy('traceability_unit_id')
            ->get(['traceability_unit_id', 'quantity']);

        if ($originalAllocations->isEmpty()) {
            if ($this->hasProductTraceabilityHistory($tenantId, $workspaceId, $productId)) {
                $this->invalid('مصرف اصلی بدون ردیابی در انباری با سابقه بچ/سریال ثبت شده است؛ برگشت خودکار مجاز نیست.');
            }

            return;
        }

        $allocatedQuantity = '0.0000';
        foreach ($originalAllocations as $allocation) {
            $allocatedQuantity = Decimal::add($allocatedQuantity, (string) $allocation->quantity);
        }
        if (Decimal::compare($allocatedQuantity, substr((string) $original->quantity, 1)) !== 0) {
            $this->invalid('تخصیص ردیابی مصرف اصلی کامل نیست؛ بازیابی خودکار امکان‌پذیر نیست.');
        }

        $existing = DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('movement_id', $reversalMovementId)
            ->orderBy('traceability_unit_id')
            ->get(['traceability_unit_id', 'quantity']);

        if ($existing->isNotEmpty()) {
            $expected = $originalAllocations->map(static fn (object $row): array => [
                'traceability_unit_id' => (int) $row->traceability_unit_id,
                'quantity' => Decimal::add((string) $row->quantity, '0'),
            ])->values()->all();
            $actual = $existing->map(static fn (object $row): array => [
                'traceability_unit_id' => (int) $row->traceability_unit_id,
                'quantity' => Decimal::add((string) $row->quantity, '0'),
            ])->values()->all();

            if ($actual !== $expected) {
                $this->invalid('تخصیص ردیابی برگشت قبلاً با مقدار دیگری ثبت شده است.');
            }

            return;
        }

        foreach ($originalAllocations as $allocation) {
            DB::table('operations_inventory_movement_traceability')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'product_id' => $productId,
                'movement_id' => $reversalMovementId,
                'traceability_unit_id' => (int) $allocation->traceability_unit_id,
                'quantity' => Decimal::add((string) $allocation->quantity, '0'),
                'created_by' => $actor->getKey(),
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Restore the exact lot/serial identities from the original sale movement.
     * Previous returns for the same order item are subtracted before allocating
     * the new positive movement, so partial returns cannot restore stock twice.
     */

    public function restoreSaleReturnMovement(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        int $saleOrderId,
        int $saleOrderItemId,
        int $originalSaleMovementId,
        int $returnId,
        int $returnMovementId,
        User $actor,
    ): void {
        $origin = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('id', $originalSaleMovementId)
            ->lockForUpdate()
            ->first(['id', 'type', 'quantity', 'reference_type', 'reference_id']);

        $returned = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('id', $returnMovementId)
            ->lockForUpdate()
            ->first(['id', 'type', 'quantity', 'reference_type', 'reference_id']);

        if (! $origin || $origin->type !== 'sale'
            || $origin->reference_type !== 'sale_order'
            || (int) $origin->reference_id !== $saleOrderId
            || Decimal::compare((string) $origin->quantity, '0') >= 0
            || ! $returned || $returned->type !== 'sale_return'
            || $returned->reference_type !== 'sale_return'
            || (int) $returned->reference_id !== $returnId
            || Decimal::compare((string) $returned->quantity, '0') <= 0) {
            $this->invalid('گردش فروش یا مرجوعی برای بازگرداندن شناسه‌های ردیابی معتبر نیست.');
        }

        if (DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('movement_id', $returnMovementId)
            ->exists()) {
            $this->invalid('ردیابی این گردش مرجوعی قبلاً ثبت شده است.');
        }

        $soldAllocations = DB::table('operations_inventory_movement_traceability')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('movement_id', $originalSaleMovementId)
            ->orderBy('id')
            ->get(['traceability_unit_id', 'quantity']);

        // Sales finalized before lot/serial support can legitimately have no
        // traceability allocations only while this warehouse has never used
        // traceability for this product. Never add an unlabelled return to a
        // warehouse with an established lot/serial history.
        if ($soldAllocations->isEmpty()) {
            if ($this->hasProductTraceabilityHistory($tenantId, $workspaceId, $productId)) {
                $this->invalid('فروش اصلی بدون ردیابی ثبت شده اما انبار سابقه بچ/سریال دارد؛ مرجوعی خودکار مجاز نیست.');
            }

            return;
        }

        $soldTraceabilityQuantity = '0.0000';
        foreach ($soldAllocations as $allocation) {
            $soldTraceabilityQuantity = Decimal::add(
                $soldTraceabilityQuantity,
                (string) $allocation->quantity,
            );
        }
        if (Decimal::compare(
            $soldTraceabilityQuantity,
            substr((string) $origin->quantity, 1),
        ) !== 0) {
            $this->invalid('تخصیص بچ/سریال فروش اصلی کامل نیست؛ بازیابی شناسه‌ها برای مرجوعی مجاز نیست.');
        }

        $returnHeader = DB::table('operations_sales_returns')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $returnId)
            ->where('sale_order_id', $saleOrderId)
            ->first(['id', 'idempotency_key']);

        if (! $returnHeader) {
            $this->invalid('سند اصلی مرجوعی فروش برای بازیابی ردیابی پیدا نشد.');
        }

        $priorReturns = DB::table('operations_sales_return_items as items')
            ->join('operations_sales_returns as returns', function ($join): void {
                $join->on('returns.id', '=', 'items.sale_return_id')
                    ->on('returns.tenant_id', '=', 'items.tenant_id')
                    ->on('returns.workspace_id', '=', 'items.workspace_id');
            })
            ->where('items.tenant_id', $tenantId)
            ->where('items.workspace_id', $workspaceId)
            ->where('items.sale_order_item_id', $saleOrderItemId)
            ->where('returns.sale_order_id', $saleOrderId)
            ->where('returns.id', '!=', $returnId)
            ->orderBy('returns.id')
            ->get(['returns.id', 'returns.idempotency_key']);

        $priorMovementIds = [];
        foreach ($priorReturns as $priorReturn) {
            $priorKey = hash(
                'sha256',
                (string) $priorReturn->idempotency_key.':'.$saleOrderItemId,
            );
            $priorMovementId = (int) DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->where('type', 'sale_return')
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $priorReturn->id)
                ->where('idempotency_key', $priorKey)
                ->value('id');

            if ($priorMovementId > 0) {
                $priorMovementIds[] = $priorMovementId;
            }
        }

        $alreadyReturned = [];
        if ($priorMovementIds !== []) {
            $previous = DB::table('operations_inventory_movement_traceability')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $productId)
                ->whereIn('movement_id', $priorMovementIds)
                ->get(['traceability_unit_id', 'quantity']);

            foreach ($previous as $allocation) {
                $unitId = (int) $allocation->traceability_unit_id;
                $alreadyReturned[$unitId] = Decimal::add(
                    $alreadyReturned[$unitId] ?? '0.0000',
                    (string) $allocation->quantity,
                );
            }
        }

        $remaining = Decimal::add((string) $returned->quantity, '0');
        $allocations = [];

        foreach ($soldAllocations as $sold) {
            if (Decimal::compare($remaining, '0') <= 0) {
                break;
            }

            $unitId = (int) $sold->traceability_unit_id;
            $soldQuantity = Decimal::add((string) $sold->quantity, '0');
            $returnedQuantity = $alreadyReturned[$unitId] ?? '0.0000';
            $available = Decimal::subtract($soldQuantity, $returnedQuantity);

            if (Decimal::compare($available, '0') < 0) {
                $this->invalid('تاریخچه مرجوعی از مقدار ردیابی‌شده فروش اصلی بیشتر است.');
            }
            if (Decimal::compare($available, '0') === 0) {
                continue;
            }

            $unitKind = DB::table('operations_inventory_traceability_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $productId)
                ->where('id', $unitId)
                ->value('kind');

            if ($unitKind === 'serial') {
                if (Decimal::compare($available, '1.0000') !== 0) {
                    $this->invalid('مقدار قابل مرجوعی شماره سریال با تاریخچه فروش سازگار نیست.');
                }
                if (Decimal::compare($remaining, '1.0000') < 0) {
                    $this->invalid('مرجوعی بخشی از یک واحد دارای شماره سریال مجاز نیست.');
                }
                $allocationQuantity = '1.0000';
            } else {
                $allocationQuantity = Decimal::compare($available, $remaining) <= 0
                    ? $available
                    : $remaining;
            }

            $allocations[] = [
                'traceability_unit_id' => $unitId,
                'quantity' => $allocationQuantity,
            ];
            $remaining = Decimal::subtract($remaining, $allocationQuantity);
        }

        if (Decimal::compare($remaining, '0') !== 0) {
            $this->invalid('مقدار مرجوعی از شناسه‌های ردیابی باقی‌مانده در فروش اصلی بیشتر است.');
        }

        foreach ($allocations as $allocation) {
            DB::table('operations_inventory_movement_traceability')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'product_id' => $productId,
                'movement_id' => $returnMovementId,
                'traceability_unit_id' => $allocation['traceability_unit_id'],
                'quantity' => $allocation['quantity'],
                'created_by' => $actor->getKey(),
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Prepare an exact lot/serial reconciliation for one stocktake product row.
     *
     * The caller must pass quantities already converted to the product stock
     * unit and must execute this method inside its stocktake transaction.
     *
     * @param  array<int, array{raw_value: string, quantity: string, format?: string|null}>  $scans
     * @return array{tracked: bool, units: list<array{traceability_unit_id: int, kind: string, identifier: string, system_quantity: string, counted_quantity: string, difference_quantity: string}>}
     */

    public function prepareStocktakeCounts(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        User $actor,
        string $systemQuantity,
        string $countedQuantity,
        array $scans,
    ): array {
        if (count($scans) > 100) {
            $this->invalid('برای هر قلم موجودی‌گیری حداکثر ۱۰۰ شناسه ردیابی مجاز است.');
        }

        $currentRows = $this->traceabilityBalances(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
        );
        $currentById = [];
        $currentKinds = [];
        $systemTraceableQuantity = '0.0000';

        foreach ($currentRows as $row) {
            $unitId = (int) $row->id;
            $quantity = Decimal::add((string) $row->system_quantity, '0');
            if ($row->kind === 'serial' && Decimal::compare($quantity, '1.0000') !== 0) {
                $this->invalid('مانده یک شماره سریال با گردش‌های ثبت‌شده سازگار نیست؛ ابتدا تاریخچه را بررسی کنید.');
            }
            $currentById[$unitId] = [
                'traceability_unit_id' => $unitId,
                'kind' => (string) $row->kind,
                'identifier' => (string) $row->identifier,
                'system_quantity' => $quantity,
                'counted_quantity' => '0.0000',
            ];
            $currentKinds[(string) $row->kind] = true;
            $systemTraceableQuantity = Decimal::add($systemTraceableQuantity, $quantity);
        }

        $scanned = [];
        $countedKinds = [];
        $totalScannedQuantity = '0.0000';

        foreach ($scans as $scan) {
            if (! is_array($scan)
                || ! is_string($scan['raw_value'] ?? null)
                || ! is_scalar($scan['quantity'] ?? null)
                || (isset($scan['format']) && ! is_string($scan['format']))) {
                $this->invalid('ساختار شناسه ردیابی موجودی‌گیری معتبر نیست.');
            }

            try {
                $rawValue = BarcodeValue::assertValid(
                    trim($scan['raw_value']),
                    isset($scan['format']) ? trim($scan['format']) : null,
                );
                $attributes = BarcodeValue::parseGs1($rawValue);
            } catch (ValidationException) {
                $this->invalid('ساختار شناسه GS1 برای موجودی‌گیری معتبر نیست.');
            }

            $unsupported = array_diff(array_keys($attributes), self::SUPPORTED_TRACEABILITY_AIS);
            if ($unsupported !== []) {
                $this->invalid('اسکن GS1 دارای ویژگی پشتیبانی‌نشده برای جرد است؛ داده‌ای حذف نشد.');
            }

            $gtin = $attributes['01'] ?? $attributes['02'] ?? $attributes['03'] ?? null;
            if (! is_string($gtin) || $gtin === '') {
                $this->invalid('هر شناسه بچ یا سریال باید همراه GTIN کالا باشد.');
            }
            $this->assertProductOwnsGtin($tenantId, $workspaceId, $productId, $gtin);

            try {
                $quantity = Decimal::add(trim((string) $scan['quantity']), '0');
            } catch (\InvalidArgumentException) {
                $this->invalid('مقدار شمارش ردیابی باید عددی با حداکثر چهار رقم اعشار باشد.');
            }

            if (Decimal::compare($quantity, '0') <= 0) {
                $this->invalid('مقدار شمارش هر شناسه ردیابی باید بیشتر از صفر باشد.');
            }

            $serial = $attributes['21'] ?? null;
            $lot = $attributes['10'] ?? null;
            if (! is_string($serial) && ! is_string($lot)) {
                $this->invalid('برای شمارش ردیابی، شماره بچ GS1 (10) یا سریال GS1 (21) لازم است.');
            }

            $kind = is_string($serial) ? 'serial' : 'lot';
            $identifier = is_string($serial) ? $serial : $lot;
            if ($kind === 'serial' && Decimal::compare($quantity, '1.0000') !== 0) {
                $this->invalid('هر شماره سریال فقط یک واحد کالا را نشان می‌دهد.');
            }

            $countedKinds[$kind] = true;
            $hash = hash('sha256', $identifier);
            $metadata = [
                'lot_code' => is_string($lot) ? $lot : null,
                'expiry_ai' => $attributes['17'] ?? null,
                'production_ai' => $attributes['11'] ?? null,
                'packaging_ai' => $attributes['13'] ?? null,
                'best_before_ai' => $attributes['15'] ?? null,
                'sell_by_ai' => $attributes['16'] ?? null,
            ];
            $identity = $kind.':'.$hash;

            if (isset($scanned[$identity])) {
                if ($kind === 'serial') {
                    $this->invalid('شماره سریال در یک موجودی‌گیری نباید بیش از یک بار اسکن شود.');
                }
                foreach ($metadata as $field => $value) {
                    if ($scanned[$identity]['metadata'][$field] !== $value) {
                        $this->invalid('اطلاعات یک بچ در اسکن‌های موجودی‌گیری با هم سازگار نیست.');
                    }
                }
                $scanned[$identity]['quantity'] = Decimal::add(
                    $scanned[$identity]['quantity'],
                    $quantity,
                );
            } else {
                $scanned[$identity] = [
                    'kind' => $kind,
                    'identifier' => $identifier,
                    'hash' => $hash,
                    'metadata' => $metadata,
                    'quantity' => $quantity,
                ];
            }

            $totalScannedQuantity = Decimal::add($totalScannedQuantity, $quantity);
        }

        $historyKinds = $this->traceabilityHistoryKinds($tenantId, $workspaceId, $productId);
        if (count($historyKinds + $currentKinds + $countedKinds) > 1) {
            $this->invalid('یک کالا در تمام انبارهای Workspace باید فقط با یک روش ثابت بچ یا سریال ردیابی شود.');
        }

        $tracked = $currentRows !== [] || $scans !== [];
        if (! $tracked) {
            return ['tracked' => false, 'baseline_initialization' => false, 'units' => []];
        }

        $hasHistory = $this->hasTraceabilityHistory(
            $tenantId,
            $workspaceId,
            $productId,
            $warehouseId,
        );
        $legacyBaselineInitialization = $currentRows === []
            && ! $hasHistory
            && $scans !== []
            && Decimal::compare($systemQuantity, '0') > 0;

        if ($legacyBaselineInitialization) {
            if (Decimal::compare($systemQuantity, $countedQuantity) !== 0) {
                $this->invalid('برای آغاز ردیابی موجودی قدیمی، ابتدا جرد عادی را انجام دهید؛ سپس مقدار دقیق موجودی فیزیکی را با بچ‌ها یا سریال‌ها ثبت کنید.');
            }
        } elseif (Decimal::compare($systemTraceableQuantity, $systemQuantity) !== 0) {
            $this->invalid('تمام موجودی فعلی این کالا دارای بچ یا سریال ثبت‌شده نیست؛ پیش از جرد، مغایرت ردیابی را رفع کنید.');
        }

        if (Decimal::compare($totalScannedQuantity, $countedQuantity) !== 0) {
            $this->invalid('جمع مقدار بچ‌ها و سریال‌های اسکن‌شده باید دقیقاً با مقدار شمارش‌شده کالا برابر باشد.');
        }

        $scannedByUnit = [];
        foreach ($scanned as $entry) {
            $unit = DB::table('operations_inventory_traceability_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $productId)
                ->where('kind', $entry['kind'])
                ->where('identifier_hash', $entry['hash'])
                ->lockForUpdate()
                ->first();

            if ($unit) {
                if ((string) $unit->identifier !== $entry['identifier']) {
                    $this->invalid('شناسه ردیابی با مقدار دیگری در کاتالوگ برخورد کرده است.');
                }
                foreach ($entry['metadata'] as $field => $value) {
                    $stored = $unit->{$field} === null ? null : (string) $unit->{$field};
                    if ($stored !== $value) {
                        $this->invalid('اطلاعات تاریخی بچ یا سریال تغییر کرده است؛ اصلاح تاریخچه قبلی مجاز نیست.');
                    }
                }
            } else {
                $unitId = (int) DB::table('operations_inventory_traceability_units')->insertGetId([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'product_id' => $productId,
                    'kind' => $entry['kind'],
                    'identifier' => $entry['identifier'],
                    'identifier_hash' => $entry['hash'],
                    ...$entry['metadata'],
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $unit = (object) [
                    'id' => $unitId,
                    'kind' => $entry['kind'],
                    'identifier' => $entry['identifier'],
                ];
            }

            $unitId = (int) $unit->id;
            if ($entry['kind'] === 'serial' && ! isset($currentById[$unitId])) {
                $serialOnHand = DB::table('operations_inventory_movement_traceability as allocations')
                    ->join('operations_inventory_movements as movements', function ($join): void {
                        $join->on('movements.id', '=', 'allocations.movement_id')
                            ->on('movements.tenant_id', '=', 'allocations.tenant_id')
                            ->on('movements.workspace_id', '=', 'allocations.workspace_id')
                            ->on('movements.product_id', '=', 'allocations.product_id');
                    })
                    ->where('allocations.tenant_id', $tenantId)
                    ->where('allocations.workspace_id', $workspaceId)
                    ->where('allocations.product_id', $productId)
                    ->where('allocations.traceability_unit_id', $unitId)
                    ->selectRaw(
                        'COALESCE(SUM(CASE WHEN movements.quantity > 0 THEN allocations.quantity ELSE -allocations.quantity END), 0) as quantity',
                    )
                    ->value('quantity');

                if (Decimal::compare((string) ($serialOnHand ?? '0'), '0') > 0) {
                    $this->invalid('این شماره سریال در انبار دیگری موجود است؛ انتقال رسمی آن را ثبت کنید.');
                }
            }

            $scannedByUnit[$unitId] = $entry['quantity'];
            if (! isset($currentById[$unitId])) {
                $currentById[$unitId] = [
                    'traceability_unit_id' => $unitId,
                    'kind' => $entry['kind'],
                    'identifier' => $entry['identifier'],
                    'system_quantity' => '0.0000',
                    'counted_quantity' => '0.0000',
                ];
            }
            if ($legacyBaselineInitialization) {
                $currentById[$unitId]['system_quantity'] = $entry['quantity'];
            }
            $currentById[$unitId]['counted_quantity'] = $entry['quantity'];
        }

        $units = [];
        foreach ($currentById as $unitId => $unit) {
            $counted = $scannedByUnit[$unitId] ?? '0.0000';
            $system = $unit['system_quantity'];
            $difference = Decimal::add($counted, '-'.$system);

            $units[] = [
                'traceability_unit_id' => (int) $unitId,
                'kind' => $unit['kind'],
                'identifier' => $unit['identifier'],
                'system_quantity' => $system,
                'counted_quantity' => $counted,
                'difference_quantity' => $difference,
            ];
        }

        usort($units, static fn (array $left, array $right): int =>
            $left['traceability_unit_id'] <=> $right['traceability_unit_id']
        );

        return [
            'tracked' => true,
            'baseline_initialization' => $legacyBaselineInitialization,
            'units' => $units,
        ];
    }

    /**
     * Persist immutable count snapshots and movement allocations after the
     * stocktake adjustment movements have been posted by the caller.
     *
     * @param  array{tracked: bool, units: list<array{traceability_unit_id: int, kind: string, identifier: string, system_quantity: string, counted_quantity: string, difference_quantity: string}>}  $prepared
     * @param  array<int, int>  $movementIds  Traceability unit ID => movement ID
     */

    public function recordStocktakeSnapshot(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $stocktakeId,
        int $stocktakeItemId,
        User $actor,
        array $prepared,
        array $movementIds,
    ): void {
        if (! ($prepared['tracked'] ?? false)) {
            return;
        }

        foreach ($prepared['units'] as $unit) {
            $unitId = (int) $unit['traceability_unit_id'];
            $difference = (string) $unit['difference_quantity'];
            $movementId = $movementIds[$unitId] ?? null;

            if (Decimal::compare($difference, '0') === 0 && $movementId !== null) {
                $this->invalid('برای شناسه بدون اختلاف نباید گردش اصلاحی ثبت شود.');
            }
            if (Decimal::compare($difference, '0') !== 0 && (! is_int($movementId) || $movementId < 1)) {
                $this->invalid('گردش اصلاح موجودی برای اختلاف بچ یا سریال پیدا نشد.');
            }

            DB::table('operations_stocktake_traceability_items')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'product_id' => $productId,
                'stocktake_id' => $stocktakeId,
                'stocktake_item_id' => $stocktakeItemId,
                'traceability_unit_id' => $unitId,
                'system_quantity' => $unit['system_quantity'],
                'counted_quantity' => $unit['counted_quantity'],
                'difference_quantity' => $difference,
                'adjustment_movement_id' => $movementId,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
            ]);

            if ($movementId !== null) {
                $allocationQuantity = Decimal::compare($difference, '0') > 0
                    ? $difference
                    : substr($difference, 1);

                DB::table('operations_inventory_movement_traceability')->insert([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'product_id' => $productId,
                    'movement_id' => $movementId,
                    'traceability_unit_id' => $unitId,
                    'quantity' => $allocationQuantity,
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
