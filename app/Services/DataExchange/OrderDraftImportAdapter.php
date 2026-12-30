<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

abstract class OrderDraftImportAdapter implements BatchImportAdapter
{
    abstract protected function kind(): string;

    abstract protected function ordersTable(): string;

    public function fields(): array
    {
        return [
            'source_reference' => 'شناسه یکتای سند در سامانه مبدأ',
            'party_code' => 'کد مشتری یا تأمین‌کننده (اختیاری)',
            'warehouse_code' => 'کد انبار',
            'currency' => 'کد ارز سه‌حرفی',
            'product_sku' => 'SKU کالا یا خدمت',
            'quantity' => 'مقدار',
            'unit_price' => 'قیمت واحد',
        ];
    }

    public function requiredFields(): array
    {
        return [
            'source_reference',
            'warehouse_code',
            'currency',
            'product_sku',
            'quantity',
            'unit_price',
        ];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        $sourceReference = trim((string) ($mapped['source_reference'] ?? ''));

        if ($sourceReference === '' || mb_strlen($sourceReference) > 100) {
            $errors['source_reference'][] = 'شناسه سند مبدأ الزامی است و باید حداکثر ۱۰۰ نویسه باشد.';
        }

        $warehouseCode = trim((string) ($mapped['warehouse_code'] ?? ''));
        $warehouse = $warehouseCode === '' || mb_strlen($warehouseCode) > 64
            ? null
            : DB::table('operations_warehouses')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $warehouseCode)
                ->where('status', 'active')
                ->first(['id']);

        if (! $warehouse) {
            $errors['warehouse_code'][] = 'کد انبار فعال و متعلق به همین Workspace نیست.';
        }

        $productSku = trim((string) ($mapped['product_sku'] ?? ''));
        $product = $productSku === '' || mb_strlen($productSku) > 80
            ? null
            : DB::table('operations_products')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('sku', $productSku)
                ->where('status', 'active')
                ->first(['id', 'type', 'track_inventory']);

        if (! $product) {
            $errors['product_sku'][] = 'SKU کالا یا خدمت فعال و متعلق به همین Workspace نیست.';
        } elseif ($this->kind() === 'sale'
            && $product->type === 'service'
            && (bool) $product->track_inventory) {
            $errors['product_sku'][] = 'خدمت فروش نباید کنترل موجودی داشته باشد.';
        }

        $currency = strtoupper(trim((string) ($mapped['currency'] ?? '')));
        if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            $errors['currency'][] = 'کد ارز باید دقیقاً سه حرف بزرگ انگلیسی باشد.';
        }

        $quantity = trim((string) ($mapped['quantity'] ?? ''));
        if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.\d{1,4})?$/D', $quantity) !== 1
            || $this->isZero($quantity)) {
            $errors['quantity'][] = 'مقدار باید مثبت و حداکثر با چهار رقم اعشار باشد.';
        }

        $unitPrice = trim((string) ($mapped['unit_price'] ?? ''));
        if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.\d{1,4})?$/D', $unitPrice) !== 1) {
            $errors['unit_price'][] = 'قیمت واحد باید صفر یا مثبت و حداکثر با چهار رقم اعشار باشد.';
        }

        if (filled($mapped['party_code'] ?? null)) {
            $partyCode = trim((string) $mapped['party_code']);
            $allowedPartyTypes = $this->kind() === 'sale'
                ? ['customer', 'both']
                : ['supplier', 'both'];
            $partyExists = $partyCode !== ''
                && mb_strlen($partyCode) <= 64
                && DB::table('operations_parties')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('code', $partyCode)
                    ->where('status', 'active')
                    ->whereIn('type', $allowedPartyTypes)
                    ->exists();

            if (! $partyExists) {
                $errors['party_code'][] = $this->kind() === 'sale'
                    ? 'کد مشتری فعال و متعلق به همین Workspace نیست.'
                    : 'کد تأمین‌کننده فعال و متعلق به همین Workspace نیست.';
            }
        }

        return $errors;
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        $sourceReference = trim((string) ($mapped['source_reference'] ?? ''));
        if ($sourceReference === '') {
            return null;
        }

        return DB::table($this->ordersTable())
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('source_reference', $sourceReference)
            ->first(['id', 'status', 'source_reference']);
    }

    public function groupKey(array $mapped): ?string
    {
        $sourceReference = trim((string) ($mapped['source_reference'] ?? ''));

        if ($sourceReference === '' || mb_strlen($sourceReference) > 100) {
            return null;
        }

        return hash('sha256', $sourceReference);
    }

    public function validateGroup(array $rows, int $tenantId, int $workspaceId): array
    {
        if (! array_is_list($rows) || $rows === []) {
            return ['group' => ['گروه سفارش باید حداقل یک قلم داشته باشد.']];
        }

        if (count($rows) > 100) {
            return ['group' => ['هر سفارش واردشده حداکثر می‌تواند ۱۰۰ قلم داشته باشد.']];
        }

        $first = $rows[0];
        $sharedFields = [
            'source_reference' => static fn (array $row): string => trim((string) ($row['source_reference'] ?? '')),
            'party_code' => static fn (array $row): string => trim((string) ($row['party_code'] ?? '')),
            'warehouse_code' => static fn (array $row): string => trim((string) ($row['warehouse_code'] ?? '')),
            'currency' => static fn (array $row): string => strtoupper(trim((string) ($row['currency'] ?? ''))),
        ];

        foreach ($sharedFields as $field => $normalize) {
            $expected = $normalize($first);

            foreach ($rows as $index => $row) {
                if ($normalize($row) !== $expected) {
                    return [
                        $field => ["مقدار {$field} در تمام ردیف‌های یک سفارش باید یکسان باشد؛ اختلاف در قلم ".($index + 1)." پیدا شد."],
                    ];
                }
            }
        }

        return [];
    }

    public function importGroup(
        SharedOperationsService $operations,
        int $workspaceId,
        User $actor,
        array $rows,
        ?object $duplicate,
        string $duplicatePolicy,
        string $idempotencyKey,
    ): array {
        if ($duplicate !== null) {
            if ($duplicatePolicy === 'skip') {
                return [
                    'status' => 'skipped',
                    'resource_id' => (int) $duplicate->id,
                    'errors' => [],
                ];
            }

            $message = $duplicatePolicy === 'update'
                ? 'به‌روزرسانی سفارش موجود از طریق Import مجاز نیست؛ پیش‌نویس را از گردش سفارش ویرایش کنید.'
                : 'شناسه سند مبدأ قبلاً در همین Workspace وارد شده است.';

            return [
                'status' => 'rejected',
                'resource_id' => (int) $duplicate->id,
                'errors' => ['source_reference' => [$message]],
            ];
        }

        $groupErrors = $this->validateGroup($rows, (int) app(CurrentTenant::class)->require()->getKey(), $workspaceId);
        if ($groupErrors !== []) {
            throw ValidationException::withMessages($groupErrors);
        }

        $tenant = app(CurrentTenant::class)->require();
        $first = $rows[0];
        $warehouseCode = trim((string) $first['warehouse_code']);
        $warehouseId = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('code', $warehouseCode)
            ->where('status', 'active')
            ->value('id');

        if ($warehouseId === null) {
            throw ValidationException::withMessages([
                'warehouse_code' => 'انبار در زمان پردازش تغییر کرده است؛ Dry Run را دوباره اجرا کنید.',
            ]);
        }

        $allowedPartyTypes = $this->kind() === 'sale'
            ? ['customer', 'both']
            : ['supplier', 'both'];
        $partyId = null;
        $partyCode = trim((string) ($first['party_code'] ?? ''));

        if ($partyCode !== '') {
            $partyId = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('code', $partyCode)
                ->where('status', 'active')
                ->whereIn('type', $allowedPartyTypes)
                ->value('id');

            if ($partyId === null) {
                throw ValidationException::withMessages([
                    'party_code' => 'طرف تجاری در زمان پردازش تغییر کرده است؛ Dry Run را دوباره اجرا کنید.',
                ]);
            }
        }

        $skus = array_values(array_unique(array_map(
            static fn (array $row): string => trim((string) ($row['product_sku'] ?? '')),
            $rows,
        )));
        $products = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->whereIn('sku', $skus)
            ->where('status', 'active')
            ->get(['id', 'sku'])
            ->keyBy('sku');

        if ($products->count() !== count($skus)) {
            throw ValidationException::withMessages([
                'product_sku' => 'یکی از کالاها در زمان پردازش غیرفعال شده یا تغییر کرده است؛ Dry Run را دوباره اجرا کنید.',
            ]);
        }

        $items = [];
        foreach ($rows as $index => $row) {
            $sku = trim((string) $row['product_sku']);
            $product = $products->get($sku);

            if (! $product) {
                throw ValidationException::withMessages([
                    'items' => 'کالای قلم '.($index + 1).' در زمان پردازش پیدا نشد.',
                ]);
            }

            $items[] = [
                'product_id' => (int) $product->id,
                'quantity' => trim((string) $row['quantity']),
                'unit_price' => trim((string) $row['unit_price']),
            ];
        }

        $data = [
            'party_id' => $partyId === null ? null : (int) $partyId,
            'warehouse_id' => (int) $warehouseId,
            'currency' => strtoupper(trim((string) $first['currency'])),
            'source_reference' => trim((string) $first['source_reference']),
            // The import group key can include a 64-character source hash
            // and exceed the legacy order column limit. Hash the entire scoped
            // key to a stable, fixed-size value before creating the order.
            'idempotency_key' => hash('sha256', $idempotencyKey),
            'items' => $items,
        ];

        $orderId = $this->kind() === 'sale'
            ? $operations->createSale($workspaceId, $actor, $data)
            : $operations->createPurchase($workspaceId, $actor, $data);

        return [
            'status' => 'imported',
            'resource_id' => $orderId,
            'errors' => [],
        ];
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
        if ($duplicate) {
            if ($duplicatePolicy === 'skip') {
                return [
                    'status' => 'skipped',
                    'resource_id' => (int) $duplicate->id,
                    'errors' => [],
                ];
            }

            $message = $duplicatePolicy === 'update'
                ? 'به‌روزرسانی سفارش موجود از طریق Import مجاز نیست؛ پیش‌نویس را از گردش سفارش ویرایش کنید.'
                : 'شناسه سند مبدأ قبلاً در همین Workspace وارد شده است.';

            return [
                'status' => 'rejected',
                'resource_id' => (int) $duplicate->id,
                'errors' => ['source_reference' => [$message]],
            ];
        }

        $tenant = app(CurrentTenant::class)->require();
        $warehouseCode = trim((string) $mapped['warehouse_code']);
        $productSku = trim((string) $mapped['product_sku']);

        $warehouseId = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('code', $warehouseCode)
            ->where('status', 'active')
            ->value('id');
        $productId = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('sku', $productSku)
            ->where('status', 'active')
            ->value('id');

        if ($warehouseId === null || $productId === null) {
            throw ValidationException::withMessages([
                'source_reference' => 'کد انبار یا SKU در زمان پردازش تغییر کرده است؛ Dry Run را دوباره اجرا کنید.',
            ]);
        }

        $partyId = null;
        if (filled($mapped['party_code'] ?? null)) {
            $allowedPartyTypes = $this->kind() === 'sale'
                ? ['customer', 'both']
                : ['supplier', 'both'];
            $partyId = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('code', trim((string) $mapped['party_code']))
                ->where('status', 'active')
                ->whereIn('type', $allowedPartyTypes)
                ->value('id');

            if ($partyId === null) {
                throw ValidationException::withMessages([
                    'party_code' => 'طرف تجاری در زمان پردازش تغییر کرده است؛ Dry Run را دوباره اجرا کنید.',
                ]);
            }
        }

        $data = [
            'party_id' => $partyId === null ? null : (int) $partyId,
            'warehouse_id' => (int) $warehouseId,
            'currency' => strtoupper(trim((string) $mapped['currency'])),
            'source_reference' => trim((string) $mapped['source_reference']),
            'idempotency_key' => $idempotencyKey,
            'items' => [[
                'product_id' => (int) $productId,
                'quantity' => trim((string) $mapped['quantity']),
                'unit_price' => trim((string) $mapped['unit_price']),
            ]],
        ];

        $orderId = $this->kind() === 'sale'
            ? $operations->createSale($workspaceId, $actor, $data)
            : $operations->createPurchase($workspaceId, $actor, $data);

        return [
            'status' => 'imported',
            'resource_id' => $orderId,
            'errors' => [],
        ];
    }

    private function isZero(string $amount): bool
    {
        $digits = str_replace('.', '', $amount);

        return $digits === '' || preg_match('/^0+$/D', $digits) === 1;
    }
}
