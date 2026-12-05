<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use Illuminate\Support\Facades\DB;

final class ProductImportAdapter implements ImportAdapter
{
    public function key(): string
    {
        return 'products';
    }

    public function fields(): array
    {
        return [
            'sku' => 'SKU / کد کالا',
            'name' => 'نام کالا یا خدمت',
            'type' => 'نوع (product/service)',
            'unit' => 'واحد اندازه‌گیری',
            'barcode' => 'بارکد',
            'description' => 'توضیحات',
            'category_id' => 'شناسه دسته‌بندی',
            'track_inventory' => 'کنترل موجودی (1/0)',
        ];
    }

    public function requiredFields(): array
    {
        return ['sku', 'name', 'type', 'unit'];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        if (trim((string) ($mapped['sku'] ?? '')) === '' || mb_strlen((string) $mapped['sku']) > 80) {
            $errors['sku'][] = 'SKU الزامی است و باید حداکثر ۸۰ نویسه باشد.';
        }

        if (trim((string) ($mapped['name'] ?? '')) === '' || mb_strlen((string) $mapped['name']) > 180) {
            $errors['name'][] = 'نام کالا یا خدمت الزامی است و باید حداکثر ۱۸۰ نویسه باشد.';
        }

        if (! in_array((string) ($mapped['type'] ?? ''), ['product', 'service'], true)) {
            $errors['type'][] = 'نوع قلم باید product یا service باشد.';
        }

        if (trim((string) ($mapped['unit'] ?? '')) === '' || mb_strlen((string) $mapped['unit']) > 32) {
            $errors['unit'][] = 'واحد اندازه‌گیری الزامی است و باید حداکثر ۳۲ نویسه باشد.';
        }

        if (filled($mapped['barcode'] ?? null) && mb_strlen((string) $mapped['barcode']) > 100) {
            $errors['barcode'][] = 'بارکد نباید بیشتر از ۱۰۰ نویسه باشد.';
        }

        if (filled($mapped['category_id'] ?? null)) {
            $categoryId = filter_var($mapped['category_id'], FILTER_VALIDATE_INT);
            if ($categoryId === false || ! DB::table('operations_categories')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $categoryId)
                ->where('status', 'active')
                ->exists()) {
                $errors['category_id'][] = 'شناسه دسته‌بندی فعال و متعلق به همین Workspace نیست.';
            }
        }

        if (filled($mapped['track_inventory'] ?? null)
            && ! in_array(strtolower(trim((string) $mapped['track_inventory'])), ['1', '0', 'true', 'false', 'yes', 'no'], true)) {
            $errors['track_inventory'][] = 'مقدار کنترل موجودی باید ۱ یا ۰ باشد.';
        }

        return $errors;
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        $query = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where(function ($nested) use ($mapped): void {
                $nested->where('sku', trim((string) $mapped['sku']));
                if (filled($mapped['barcode'] ?? null)) {
                    $nested->orWhere('barcode', trim((string) $mapped['barcode']));
                }
            });

        return $query->first();
    }

    public function importRow(
        SharedOperationsService $operations,
        int $workspaceId,
        User $actor,
        array $mapped,
        ?object $duplicate,
        string $duplicatePolicy,
        string $idempotencyKey,
    ): array {
        $type = (string) $mapped['type'];
        $track = strtolower(trim((string) ($mapped['track_inventory'] ?? '1')));
        $data = [
            'sku' => trim((string) $mapped['sku']),
            'name' => trim((string) $mapped['name']),
            'type' => $type,
            'unit' => trim((string) $mapped['unit']),
            'barcode' => filled($mapped['barcode'] ?? null) ? trim((string) $mapped['barcode']) : null,
            'description' => filled($mapped['description'] ?? null) ? trim((string) $mapped['description']) : null,
            'category_id' => filled($mapped['category_id'] ?? null) ? (int) $mapped['category_id'] : null,
            'track_inventory' => $type === 'product' && ! in_array($track, ['0', 'false', 'no'], true),
            'attributes' => [],
            'idempotency_key' => $idempotencyKey,
        ];

        if ($duplicate) {
            if ($duplicatePolicy === 'skip') {
                return ['status' => 'skipped', 'resource_id' => (int) $duplicate->id, 'errors' => []];
            }

            if ($duplicatePolicy !== 'update') {
                return ['status' => 'rejected', 'resource_id' => null, 'errors' => ['duplicate' => ['کالا یا بارکد تکراری است.']]];
            }

            $data['expected_revision'] = (int) ($duplicate->revision ?? 1);
            $operations->updateProduct($workspaceId, (int) $duplicate->id, $actor, $data);

            return ['status' => 'imported', 'resource_id' => (int) $duplicate->id, 'errors' => []];
        }

        $id = $operations->storeProduct($workspaceId, $actor, $data);

        return ['status' => 'imported', 'resource_id' => $id, 'errors' => []];
    }
}
