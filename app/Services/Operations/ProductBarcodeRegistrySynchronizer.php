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
    public function ensureLegacyPrimaryBarcode(int $tenantId, int $workspaceId, object $product, User $actor): void
    {
        $value = BarcodeValue::normalize((string) ($product->barcode ?? ''));
        if ($value === '') {
            return;
        }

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
                'value' => 'بارکد اصلی این کالا به محصول دیگری اختصاص یافته است.',
            ]);
        }

        if ($existing && $existing->status !== 'active') {
            throw ValidationException::withMessages([
                'value' => 'بارکد اصلی این کالا قبلاً غیرفعال شده است.',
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

        if (! $existing || ! (bool) $existing->is_primary) {
            $eventKey = hash('sha256', 'legacy-primary|'.$tenantId.'|'.$workspaceId.'|'.$product->id.'|'.$valueHash);
            $eventExists = DB::table('operations_product_barcode_events')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('idempotency_key', $eventKey)
                ->exists();

            if (! $eventExists) {
                DB::table('operations_product_barcode_events')->insert([
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'product_id' => $product->id,
                    'actor_user_id' => $actor->getKey(),
                    'event_type' => 'barcode_primary_reconciled',
                    'idempotency_key' => $eventKey,
                    'payload_hash' => hash('sha256', json_encode([
                        'product_id' => (int) $product->id,
                        'value_hash' => $valueHash,
                        'source' => 'legacy_barcode',
                    ], JSON_THROW_ON_ERROR)),
                    'metadata' => json_encode([
                        'barcode_id' => $barcodeId,
                        'value_hash' => $valueHash,
                        'source' => 'legacy_barcode',
                    ], JSON_THROW_ON_ERROR),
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
