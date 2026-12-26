<?php

namespace App\Services\Integrations;

use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\SalesOrderDraftImportAdapter;
use App\Services\Operations\SharedOperationsService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CommerceOrderDraftImportService
{
    private const MAX_ROWS = 1000;

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly SalesOrderDraftImportAdapter $salesOrders,
        private readonly SharedOperationsService $operations,
    ) {}

    /**
     * Import a provider page through Lenya's existing grouped sales-draft
     * adapter. This deliberately creates Drafts only; it never posts a sale,
     * reserves stock, or writes a journal entry.
     *
     * @param  list<array<string, string>>  $rows
     * @return int number of newly created local Draft orders
     */
    public function import(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        User $actor,
        array $rows,
        string $operationIdempotencyKey,
    ): int {
        $tenant = $this->currentTenant->require();
        if ((int) $tenant->getKey() !== $tenantId) {
            throw new AuthorizationException('Active tenant scope does not match the commerce order import.');
        }

        if (! array_is_list($rows) || count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'sales_order_drafts' => ['بسته سفارش کانال باید فهرست معتبر و حداکثر شامل ۱۰۰۰ ردیف باشد.'],
            ]);
        }

        if ($rows === []) {
            return 0;
        }

        return DB::transaction(function () use (
            $tenantId,
            $workspaceId,
            $branchId,
            $actor,
            $rows,
            $operationIdempotencyKey,
        ): int {
            $workspace = Workspace::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($workspaceId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

            $branchExists = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $branchId)
                ->exists();

            if (! $branchExists) {
                throw new AuthorizationException('Branch does not belong to the requested Workspace.');
            }

            $fieldNames = array_keys($this->salesOrders->fields());
            $groups = [];

            foreach ($rows as $index => $sourceRow) {
                if (! is_array($sourceRow) || array_is_list($sourceRow)) {
                    throw ValidationException::withMessages([
                        "sales_order_drafts.{$index}" => ['ساختار ردیف سفارش مبدأ معتبر نیست.'],
                    ]);
                }

                if (array_diff(array_keys($sourceRow), $fieldNames) !== []) {
                    throw ValidationException::withMessages([
                        "sales_order_drafts.{$index}" => ['ردیف سفارش شامل فیلدهای پشتیبانی‌نشده است.'],
                    ]);
                }

                $mapped = [];
                foreach ($fieldNames as $field) {
                    $value = $sourceRow[$field] ?? '';
                    // Monetary and quantity values must arrive as strings (or
                    // integers) so no binary floating-point value is trusted.
                    if (! is_string($value) && ! is_int($value)) {
                        throw ValidationException::withMessages([
                            "sales_order_drafts.{$index}.{$field}" => ['مقدار فیلد باید متن دقیق و نرمال‌شده باشد.'],
                        ]);
                    }

                    $mapped[$field] = trim((string) $value);
                }

                $rowErrors = $this->salesOrders->validateRow($mapped, $tenantId, $workspaceId);
                if ($rowErrors !== []) {
                    $errors = [];
                    foreach ($rowErrors as $field => $messages) {
                        $errors["sales_order_drafts.{$index}.{$field}"] = $messages;
                    }
                    throw ValidationException::withMessages($errors);
                }

                $groupKey = $this->salesOrders->groupKey($mapped);
                if ($groupKey === null) {
                    throw ValidationException::withMessages([
                        "sales_order_drafts.{$index}.source_reference" => ['شناسه سفارش مبدأ معتبر نیست.'],
                    ]);
                }

                $groups[$groupKey][] = $mapped;
            }

            $imported = 0;
            foreach ($groups as $groupKey => $groupRows) {
                $groupErrors = $this->salesOrders->validateGroup($groupRows, $tenantId, $workspaceId);
                if ($groupErrors !== []) {
                    throw ValidationException::withMessages($groupErrors);
                }

                $warehouse = DB::table('operations_warehouses')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('code', $groupRows[0]['warehouse_code'])
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first(['id', 'branch_id']);

                if (! $warehouse || $warehouse->branch_id === null
                    || (int) $warehouse->branch_id !== $branchId) {
                    throw ValidationException::withMessages([
                        'warehouse_code' => ['انبار سفارش باید فعال و متعلق به شعبه همین عملیات باشد.'],
                    ]);
                }

                $duplicate = $this->salesOrders->findDuplicate($tenantId, $workspaceId, $groupRows[0]);
                if ($duplicate !== null) {
                    $this->assertDuplicateOrderMatchesProviderRows(
                        $tenantId,
                        $workspaceId,
                        (int) $duplicate->id,
                        (int) $warehouse->id,
                        $groupRows,
                    );
                }
                $groupIdempotencyKey = hash(
                    'sha256',
                    'commerce-channel:'.$operationIdempotencyKey.':sales-order:'.$groupKey,
                );
                $result = $this->salesOrders->importGroup(
                    $this->operations,
                    $workspaceId,
                    $actor,
                    $groupRows,
                    $duplicate,
                    'skip',
                    $groupIdempotencyKey,
                );

                if (! in_array($result['status'], ['imported', 'skipped'], true)) {
                    throw ValidationException::withMessages(
                        $result['errors'] !== []
                            ? $result['errors']
                            : ['sales_order_drafts' => ['ایجاد پیش‌نویس سفارش از کانال فروش ناموفق بود.']],
                    );
                }

                if ($result['status'] === 'imported') {
                    $imported++;
                }
            }

            return $imported;
        }, 3);
    }

    /**
     * A repeated provider order is a no-op only when its imported business
     * fields still match the local order. Changed remote content must be
     * surfaced for review, never silently skipped or used to overwrite a Draft.
     *
     * @param  list<array<string, string>>  $rows
     */
    private function assertDuplicateOrderMatchesProviderRows(
        int $tenantId,
        int $workspaceId,
        int $saleOrderId,
        int $warehouseId,
        array $rows,
    ): void {
        $order = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $saleOrderId)
            ->lockForUpdate()
            ->first(['party_id', 'warehouse_id', 'currency', 'total_amount']);

        if (! $order) {
            throw ValidationException::withMessages([
                'source_reference' => ['سفارش مبدأ موجود در زمان تطبیق پیدا نشد؛ دریافت را دوباره بررسی کنید.'],
            ]);
        }

        $first = $rows[0];
        $partyCode = trim((string) ($first['party_code'] ?? ''));
        $partyId = $partyCode === ''
            ? null
            : DB::table('operations_parties')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $partyCode)
                ->lockForUpdate()
                ->value('id');
        $existingPartyId = $order->party_id === null ? null : (int) $order->party_id;

        if ($existingPartyId !== ($partyId === null ? null : (int) $partyId)
            || (int) $order->warehouse_id !== $warehouseId
            || strtoupper((string) $order->currency) !== strtoupper((string) $first['currency'])) {
            throw ValidationException::withMessages([
                'source_reference' => ['محتوای سفارش مبدأ با پیش‌نویس محلی متفاوت است؛ سفارش موجود را بازبینی کنید.'],
            ]);
        }

        $expectedItems = array_map(
            static fn (array $row): array => [
                'sku' => trim((string) $row['product_sku']),
                'quantity' => Decimal::add('0.0000', (string) $row['quantity']),
                'unit_price' => Decimal::add('0.0000', (string) $row['unit_price']),
            ],
            $rows,
        );

        $existingItems = DB::table('operations_sales_order_items as items')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'items.product_id')
                    ->on('products.tenant_id', '=', 'items.tenant_id')
                    ->on('products.workspace_id', '=', 'items.workspace_id');
            })
            ->where('items.tenant_id', $tenantId)
            ->where('items.workspace_id', $workspaceId)
            ->where('items.sale_order_id', $saleOrderId)
            ->lockForUpdate()
            ->get(['products.sku', 'items.quantity', 'items.unit_price'])
            ->map(static fn (object $item): array => [
                'sku' => trim((string) $item->sku),
                'quantity' => Decimal::add('0.0000', (string) $item->quantity),
                'unit_price' => Decimal::add('0.0000', (string) $item->unit_price),
            ])
            ->all();

        $sortItems = static function (array &$items): void {
            usort($items, static function (array $left, array $right): int {
                return [$left['sku'], $left['quantity'], $left['unit_price']]
                    <=> [$right['sku'], $right['quantity'], $right['unit_price']];
            });
        };
        $sortItems($expectedItems);
        $sortItems($existingItems);

        $expectedTotal = '0.0000';
        try {
            foreach ($rows as $row) {
                $expectedTotal = Decimal::add(
                    $expectedTotal,
                    Decimal::multiply((string) $row['quantity'], (string) $row['unit_price']),
                );
            }
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages([
                'source_reference' => ['مبلغ سفارش مبدأ خارج از محدوده دقت مالی است و قابل تطبیق نیست.'],
            ]);
        }

        if ($expectedItems !== $existingItems
            || Decimal::compare((string) $order->total_amount, $expectedTotal) !== 0) {
            throw ValidationException::withMessages([
                'source_reference' => ['محتوای سفارش مبدأ با سفارش محلی تغییر کرده است؛ پیش‌نویس موجود را بازبینی کنید.'],
            ]);
        }
    }
}
