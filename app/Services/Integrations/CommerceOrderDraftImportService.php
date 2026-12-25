<?php

namespace App\Services\Integrations;

use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\SalesOrderDraftImportAdapter;
use App\Services\Operations\SharedOperationsService;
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
}
