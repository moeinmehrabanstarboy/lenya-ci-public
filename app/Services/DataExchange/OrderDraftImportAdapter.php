<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use Illuminate\Support\Facades\DB;

abstract class OrderDraftImportAdapter implements ImportAdapter
{
    abstract protected function kind(): string;

    abstract protected function ordersTable(): string;

    public function fields(): array
    {
        return [
            'source_reference' => 'شناسه یکتای سند در سامانه مبدأ',
            'party_id' => 'شناسه مشتری یا تأمین‌کننده',
            'warehouse_id' => 'شناسه انبار',
            'currency' => 'کد ارز سه‌حرفی',
            'product_id' => 'شناسه کالا یا خدمت',
            'quantity' => 'مقدار',
            'unit_price' => 'قیمت واحد',
        ];
    }

    public function requiredFields(): array
    {
        return [
            'source_reference',
            'warehouse_id',
            'currency',
            'product_id',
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

        $warehouseId = filter_var($mapped['warehouse_id'] ?? null, FILTER_VALIDATE_INT);
        $warehouse = $warehouseId === false || $warehouseId < 1
            ? null
            : DB::table('operations_warehouses')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $warehouseId)
                ->where('status', 'active')
                ->first(['id']);

        if (! $warehouse) {
            $errors['warehouse_id'][] = 'انبار فعال و متعلق به همین Workspace انتخاب نشده است.';
        }

        $productId = filter_var($mapped['product_id'] ?? null, FILTER_VALIDATE_INT);
        $product = $productId === false || $productId < 1
            ? null
            : DB::table('operations_products')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $productId)
                ->where('status', 'active')
                ->first(['id', 'type', 'track_inventory']);

        if (! $product) {
            $errors['product_id'][] = 'کالا یا خدمت فعال و متعلق به همین Workspace نیست.';
        } elseif ($this->kind() === 'sale'
            && $product->type === 'service'
            && (bool) $product->track_inventory) {
            $errors['product_id'][] = 'خدمت فروش نباید کنترل موجودی داشته باشد.';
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

        if (filled($mapped['party_id'] ?? null)) {
            $partyId = filter_var($mapped['party_id'], FILTER_VALIDATE_INT);
            $allowedPartyTypes = $this->kind() === 'sale'
                ? ['customer', 'both']
                : ['supplier', 'both'];
            $partyExists = $partyId !== false
                && $partyId > 0
                && DB::table('operations_parties')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $partyId)
                    ->where('status', 'active')
                    ->whereIn('type', $allowedPartyTypes)
                    ->exists();

            if (! $partyExists) {
                $errors['party_id'][] = $this->kind() === 'sale'
                    ? 'مشتری فعال و متعلق به همین Workspace انتخاب نشده است.'
                    : 'تأمین‌کننده فعال و متعلق به همین Workspace انتخاب نشده است.';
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

        $data = [
            'party_id' => filled($mapped['party_id'] ?? null) ? (int) $mapped['party_id'] : null,
            'warehouse_id' => (int) $mapped['warehouse_id'],
            'currency' => strtoupper(trim((string) $mapped['currency'])),
            'source_reference' => trim((string) $mapped['source_reference']),
            'idempotency_key' => $idempotencyKey,
            'items' => [[
                'product_id' => (int) $mapped['product_id'],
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
