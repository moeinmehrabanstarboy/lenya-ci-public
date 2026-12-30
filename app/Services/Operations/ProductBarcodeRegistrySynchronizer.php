<?php

namespace App\Services\Operations;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @internal Call only from an already-authorized catalog mutation transaction.
 */
class ProductBarcodeRegistrySynchronizer
{
    public function ensureLegacyPrimaryBarcode(
        int $tenantId,
        int $workspaceId,
        object $product,
        User $actor,
        string $idempotencyKey,
        string $previousValue = '',
    ): void
    {
        $value = BarcodeValue::normalize((string) ($product->barcode ?? ''));
        if ($value === '') {
            return;
        }

        try {
            // A legacy products.barcode value is still a product-wide identifier.
            // Never promote lot, expiry, serial or supplemental GS1 data to an alias.
            $value = BarcodeValue::assertProductIdentifier($value);
        } catch (ValidationException) {
            return;
        }

        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای همگام‌سازی بارکد معتبر نیست.',
            ]);
        }

        $previousValue = BarcodeValue::normalize($previousValue);
        $previousValueHash = $previousValue !== '' ? hash('sha256', $previousValue) : null;

        $legacyCollision = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereNotNull('barcode')
            ->where('barcode', $value)
            ->where('id', '!=', $product->id)
            ->get(['id', 'barcode'])
            ->first(fn (object $row): bool => (string) $row->barcode === $value);

        if ($legacyCollision) {
            // Existing legacy ambiguity must be repaired explicitly, never guessed.
            return;
        }

        $valueHash = hash('sha256', $value);
        $existing = DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('value_hash', $valueHash)
            ->lockForUpdate()
            ->first();

        if ($existing && (int) $existing->product_id !== (int) $product->id) {
            throw ValidationException::withMessages([
                'barcode' => 'بارکد اصلی این کالا به محصول دیگری اختصاص یافته است.',
            ]);
        }

        if ($existing && $existing->status !== 'active') {
            throw ValidationException::withMessages([
                'barcode' => 'بارکد اصلی این کالا قبلاً غیرفعال شده است.',
            ]);
        }

        $barcodeId = $existing ? (int) $existing->id : (int) DB::table('operations_product_barcodes')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'product_id' => $product->id,
            'value' => $value,
            'value_hash' => $valueHash,
            'format' => null,
            'is_primary' => true,
            'status' => 'active',
            'created_by' => $actor->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $previousPrimary = DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $product->id)
            ->where('status', 'active')
            ->where('is_primary', true)
            ->where('id', '!=', $barcodeId)
            ->orderBy('id')
            ->lockForUpdate()
            ->first(['id', 'value_hash']);

        if ($existing && ! (bool) $existing->is_primary) {
            DB::table('operations_product_barcodes')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $product->id)
                ->update(['is_primary' => false, 'updated_at' => now()]);
            DB::table('operations_product_barcodes')
                ->where('id', $barcodeId)
                ->update(['is_primary' => true, 'updated_at' => now()]);
        } else {
            DB::table('operations_product_barcodes')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('product_id', $product->id)
                ->where('id', '!=', $barcodeId)
                ->where('is_primary', true)
                ->update(['is_primary' => false, 'updated_at' => now()]);
        }

        $primaryChanged = ($existing !== null && ! (bool) $existing->is_primary)
            || $previousPrimary !== null
            || ($previousValueHash !== null && ! hash_equals($previousValueHash, $valueHash));

        if (! $existing || $primaryChanged) {
            $previousPrimaryValueHash = $previousPrimary
                ? (string) $previousPrimary->value_hash
                : ($previousValueHash !== null && ! hash_equals($previousValueHash, $valueHash)
                    ? $previousValueHash
                    : null);
            $previousPrimaryBarcodeId = $previousPrimary ? (int) $previousPrimary->id : null;
            $eventType = $primaryChanged ? 'barcode_primary_changed' : 'barcode_primary_reconciled';
            $eventPayload = [
                'product_id' => (int) $product->id,
                'barcode_id' => $barcodeId,
                'value_hash' => $valueHash,
                'previous_primary_barcode_id' => $previousPrimaryBarcodeId,
                'previous_primary_value_hash' => $previousPrimaryValueHash,
                'source' => $primaryChanged ? 'catalog_primary_update' : 'legacy_barcode',
            ];
            $eventKey = $primaryChanged
                ? hash('sha256', 'primary-change|'.$tenantId.'|'.$workspaceId.'|'.$product->id.'|'.$idempotencyKey.'|'.$barcodeId)
                : hash('sha256', 'legacy-primary|'.$tenantId.'|'.$workspaceId.'|'.$product->id.'|'.$valueHash.'|'.$barcodeId);
            $payloadHash = hash('sha256', json_encode($eventPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingEvent = DB::table('operations_product_barcode_events')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('idempotency_key', $eventKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)
                    || (int) $existingEvent->product_id !== (int) $product->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای تغییر دیگری در شناسه کالا استفاده شده است.',
                    ]);
                }
            } else {
                DB::table('operations_product_barcode_events')->insert([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'product_id' => $product->id,
                    'actor_user_id' => $actor->getKey(),
                    'event_type' => $eventType,
                    'idempotency_key' => $eventKey,
                    'payload_hash' => $payloadHash,
                    'metadata' => json_encode($eventPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'occurred_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * @return array{barcode_id:int, value_hash:string, source:string}|null
     */
    public function deactivateLegacyPrimaryBarcode(
        int $tenantId,
        int $workspaceId,
        int $productId,
        string $previousValue,
        User $actor,
        string $catalogIdempotencyKey,
        string $source = 'catalog_product_update',
    ): ?array {
        $value = BarcodeValue::normalize($previousValue);
        if ($value === '') {
            return null;
        }

        $barcode = DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('value_hash', hash('sha256', $value))
            ->lockForUpdate()
            ->first();

        if (! $barcode || $barcode->status !== 'active' || ! (bool) $barcode->is_primary) {
            return null;
        }

        $payloadHash = hash('sha256', json_encode([
            'product_id' => $productId,
            'barcode_id' => (int) $barcode->id,
            'value_hash' => (string) $barcode->value_hash,
            'source' => $source,
            'action' => 'deactivate_primary',
        ], JSON_THROW_ON_ERROR));
        $eventKey = hash(
            'sha256',
            'primary-clear|'.$source.'|'.$tenantId.'|'.$workspaceId.'|'.$productId.'|'.$catalogIdempotencyKey.'|'.$barcode->id,
        );

        $existingEvent = DB::table('operations_product_barcode_events')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('idempotency_key', $eventKey)
            ->first();

        if ($existingEvent) {
            if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)
                || (int) $existingEvent->product_id !== $productId) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید قبلاً برای تغییر دیگری در شناسه کالا استفاده شده است.',
                ]);
            }

            return null;
        }

        DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('product_id', $productId)
            ->where('id', $barcode->id)
            ->update([
                'status' => 'inactive',
                'is_primary' => false,
                'updated_at' => now(),
            ]);

        DB::table('operations_product_barcode_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'product_id' => $productId,
            'actor_user_id' => $actor->getKey(),
            'event_type' => 'barcode_removed',
            'idempotency_key' => $eventKey,
            'payload_hash' => $payloadHash,
            'metadata' => json_encode([
                'barcode_id' => (int) $barcode->id,
                'value_hash' => (string) $barcode->value_hash,
                'was_primary' => true,
                'source' => $source,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'barcode_id' => (int) $barcode->id,
            'value_hash' => (string) $barcode->value_hash,
            'source' => $source,
        ];
    }
}
