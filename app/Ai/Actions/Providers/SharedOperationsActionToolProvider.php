<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SharedOperationsActionToolProvider implements ExecutableAiToolProvider
{
    public function __construct(
        private readonly SharedOperationsService $operations,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @return list<array<string, mixed>> */
    public function definitions(array $trustedContext = []): array
    {
        $base = [
            'version' => '1.0.0',
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['operations.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'business_write',
            'requires_approval' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 5,
            'idempotency' => 'required',
            'preview_schema' => $this->previewSchema(),
            'output_schema' => $this->outputSchema(),
        ];

        $simple = [
            [
                'key' => 'operations.party.create',
                'title' => 'ثبت طرف تجاری',
                'description' => 'Create a customer, supplier or combined business party in the active operations workspace.',
                'required' => ['name', 'type'],
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                    'type' => ['type' => 'string', 'enum' => ['customer', 'supplier', 'both']],
                    'phone' => ['type' => 'string', 'maxLength' => 40],
                    'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 190],
                ],
            ],
            [
                'key' => 'operations.category.create',
                'title' => 'ثبت دسته‌بندی عملیات',
                'description' => 'Create a category in the active operations workspace.',
                'required' => ['name'],
                'properties' => ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120]],
            ],
            [
                'key' => 'operations.warehouse.create',
                'title' => 'ثبت انبار',
                'description' => 'Create a warehouse in the active operations workspace and optionally scope it to an accessible branch.',
                'required' => ['name'],
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                    'branch_id' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            [
                'key' => 'operations.unit.create',
                'title' => 'ثبت واحد اندازه‌گیری',
                'description' => 'Create a measurement unit in the active operations workspace.',
                'required' => ['name', 'category'],
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 32],
                    'symbol' => ['type' => 'string', 'maxLength' => 24],
                    'category' => ['type' => 'string', 'enum' => ['mass', 'count', 'packaging', 'volume', 'length', 'area', 'custom']],
                    'ucum_code' => ['type' => 'string', 'maxLength' => 32],
                    'description' => ['type' => 'string', 'maxLength' => 1000],
                    'factor_to_base' => ['type' => 'number', 'exclusiveMinimum' => 0],
                ],
            ],
            [
                'key' => 'operations.product.create',
                'title' => 'ثبت کالا یا خدمت',
                'description' => 'Create a product or service. The server supplies idempotency and enforces product, unit and inventory rules.',
                'required' => ['name', 'type', 'unit'],
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                    'type' => ['type' => 'string', 'enum' => ['product', 'service']],
                    'unit' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 32],
                    'barcode' => ['type' => 'string', 'maxLength' => 100],
                    'description' => ['type' => 'string', 'maxLength' => 5000],
                    'attributes' => [
                        'type' => 'array',
                        'maxItems' => 20,
                        'items' => ['type' => 'string', 'maxLength' => 255],
                    ],
                    'category_id' => ['type' => 'integer', 'minimum' => 1],
                    'track_inventory' => ['type' => 'boolean'],
                ],
            ],
        ];

        $definitions = [];
        foreach ($simple as $tool) {
            $definitions[] = [
                ...$base,
                'key' => $tool['key'],
                'title' => $tool['title'],
                'description' => $tool['description'].' Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => $tool['required'],
                    'properties' => $tool['properties'],
                ],
            ];
        }

        $draftItems = [
            'type' => 'array',
            'minItems' => 1,
            'maxItems' => 100,
            'items' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['product_id', 'quantity', 'unit_price'],
                'properties' => [
                    'product_id' => ['type' => 'integer', 'minimum' => 1],
                    'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0],
                    'unit_price' => ['type' => 'number', 'minimum' => 0],
                    'unit_id' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
        ];

        foreach ([
            [
                'key' => 'operations.purchase.draft.create',
                'title' => 'ایجاد پیش‌نویس خرید',
                'description' => 'Create a non-final purchase draft. No stock receipt, posting or settlement occurs.',
                'extra' => [],
            ],
            [
                'key' => 'operations.sale.draft.create',
                'title' => 'ایجاد پیش‌نویس فروش',
                'description' => 'Create a non-final sales draft. No stock posting, reservation or settlement occurs.',
                'extra' => ['price_list_id' => ['type' => 'integer', 'minimum' => 1]],
            ],
        ] as $draft) {
            $definitions[] = [
                ...$base,
                'key' => $draft['key'],
                'title' => $draft['title'],
                'description' => $draft['description'].' Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['warehouse_id', 'currency', 'items'],
                    'properties' => [
                        'warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                        'party_id' => ['type' => 'integer', 'minimum' => 1],
                        ...$draft['extra'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Za-z]{3}$'],
                        'items' => $draftItems,
                    ],
                ],
            ];
        }

        $definitions[] = [
            ...$base,
            'key' => 'operations.party.update',
            'title' => 'ویرایش طرف تجاری',
            'description' => 'Update party contact and classification data with optimistic revision checking and server-generated idempotency. Requires explicit preview and approval.',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['party_id', 'expected_revision', 'name', 'type'],
                'properties' => [
                    'party_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                    'type' => ['type' => 'string', 'enum' => ['customer', 'supplier', 'both']],
                    'phone' => ['type' => 'string', 'maxLength' => 40],
                    'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 190],
                ],
            ],
        ];
        $definitions[] = [
            ...$base,
            'key' => 'operations.unit.update',
            'title' => 'ویرایش واحد اندازه‌گیری',
            'description' => 'Update a custom measurement unit. System units and units whose meaning is already used are protected by the domain service. Requires explicit preview and approval.',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['unit_id', 'name', 'category'],
                'properties' => [
                    'unit_id' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 32],
                    'category' => ['type' => 'string', 'enum' => ['mass', 'count', 'packaging', 'volume', 'length', 'area', 'custom']],
                    'symbol' => ['type' => 'string', 'maxLength' => 24],
                    'ucum_code' => ['type' => 'string', 'maxLength' => 32],
                    'description' => ['type' => 'string', 'maxLength' => 1000],
                    'factor_to_base' => ['type' => 'number', 'exclusiveMinimum' => 0],
                ],
            ],
        ];
        $definitions[] = [
            ...$base,
            'key' => 'operations.product.update',
            'title' => 'ویرایش کالا یا خدمت',
            'description' => 'Update product catalogue fields with idempotency and revision/history constraints enforced by the domain service. Requires explicit preview and approval.',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['product_id', 'name', 'type', 'unit_id', 'expected_revision', 'category_id'],
                'properties' => [
                    'product_id' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                    'type' => ['type' => 'string', 'enum' => ['product', 'service']],
                    'unit_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'category_id' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'barcode' => ['type' => 'string', 'maxLength' => 100],
                    'description' => ['type' => 'string', 'maxLength' => 5000],
                    'track_inventory' => ['type' => 'boolean'],
                    'attributes' => [
                        'type' => 'object',
                        'maxProperties' => 20,
                        'additionalProperties' => ['type' => 'string', 'maxLength' => 100],
                    ],
                ],
            ],
        ];
        $definitions[] = [
            ...$base,
            'key' => 'operations.product.unit_conversion.set',
            'title' => 'تعریف تبدیل واحد اختصاصی کالا',
            'description' => 'Define or replace a product-specific conversion from a local/package unit to the product stock unit. The domain service restricts eligible dimensions and verifies tenant/workspace ownership. Requires explicit preview and approval.',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['product_id', 'from_unit_id', 'purpose', 'factor'],
                'properties' => [
                    'product_id' => ['type' => 'integer', 'minimum' => 1],
                    'from_unit_id' => ['type' => 'integer', 'minimum' => 1],
                    'purpose' => ['type' => 'string', 'enum' => ['purchase', 'sales', 'all']],
                    'factor' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 1000000000],
                ],
            ],
        ];
        $definitions[] = [
            ...$base,
            'key' => 'operations.category.update',
            'title' => 'ویرایش دسته‌بندی',
            'description' => 'Rename a category in the active workspace. Existing product-history invariants are enforced by the domain service. Requires explicit preview and approval.',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['category_id', 'name'],
                'properties' => [
                    'category_id' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                ],
            ],
        ];
        $definitions[] = [
            ...$base,
            'key' => 'operations.warehouse.update',
            'title' => 'ویرایش انبار',
            'description' => 'Update warehouse name and branch scope. Existing history and branch-access invariants are enforced by the domain service. Requires explicit preview and approval.',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['warehouse_id', 'name', 'branch_id'],
                'properties' => [
                    'warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                    'branch_id' => ['type' => ['integer', 'null'], 'minimum' => 1],
                ],
            ],
        ];

        foreach ([
            ['key' => 'operations.party.status.set', 'title' => 'تغییر وضعیت طرف تجاری', 'id' => 'party_id', 'kind' => 'party'],
            ['key' => 'operations.category.status.set', 'title' => 'تغییر وضعیت دسته‌بندی', 'id' => 'category_id', 'kind' => 'category'],
            ['key' => 'operations.warehouse.status.set', 'title' => 'تغییر وضعیت انبار', 'id' => 'warehouse_id', 'kind' => 'warehouse'],
            ['key' => 'operations.unit.status.set', 'title' => 'تغییر وضعیت واحد اندازه‌گیری', 'id' => 'unit_id', 'kind' => 'unit'],
            ['key' => 'operations.product.status.set', 'title' => 'تغییر وضعیت کالا یا خدمت', 'id' => 'product_id', 'kind' => 'product'],
        ] as $statusTool) {
            $definitions[] = [
                ...$base,
                'key' => $statusTool['key'],
                'title' => $statusTool['title'],
                'description' => 'Change the active/inactive status of a record inside the authorized workspace. Existing domain invariants remain enforced. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [$statusTool['id'], 'status'],
                    'properties' => [
                        $statusTool['id'] => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                    ],
                ],
            ];
        }

        foreach ([
            [
                'key' => 'operations.inventory.adjust.create',
                'title' => 'اصلاح موجودی انبار',
                'description' => 'Record a non-valued manual stock adjustment. Opening valuation and unit-cost fields are intentionally unavailable in this tool.',
                'required' => ['warehouse_id', 'product_id', 'quantity', 'direction', 'reason'],
                'properties' => [
                    'warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                    'product_id' => ['type' => 'integer', 'minimum' => 1],
                    'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0],
                    'direction' => ['type' => 'string', 'enum' => ['in', 'out']],
                    'unit_id' => ['type' => 'integer', 'minimum' => 1],
                    'reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 255],
                ],
            ],
            [
                'key' => 'operations.inventory.transfer.create',
                'title' => 'انتقال موجودی بین انبارها',
                'description' => 'Transfer stock between two active warehouses in the same authorized branch. Cross-branch transfers use the dedicated branch-transfer workflow.',
                'required' => ['from_warehouse_id', 'to_warehouse_id', 'product_id', 'quantity', 'reason'],
                'properties' => [
                    'from_warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                    'to_warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                    'product_id' => ['type' => 'integer', 'minimum' => 1],
                    'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0],
                    'unit_id' => ['type' => 'integer', 'minimum' => 1],
                    'reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 255],
                ],
            ],
            [
                'key' => 'operations.inventory.stocktake.record',
                'title' => 'ثبت انبارگردانی',
                'description' => 'Record a bounded stocktake and reconcile counted quantities through the existing inventory domain service. Requires explicit approval.',
                'required' => ['warehouse_id', 'reason', 'items'],
                'properties' => [
                    'warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                    'reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 255],
                    'items' => [
                        'type' => 'array',
                        'minItems' => 1,
                        'maxItems' => 100,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['product_id', 'counted_quantity'],
                            'properties' => [
                                'product_id' => ['type' => 'integer', 'minimum' => 1],
                                'unit_id' => ['type' => 'integer', 'minimum' => 1],
                                'counted_quantity' => ['type' => 'number', 'minimum' => 0],
                                'note' => ['type' => 'string', 'maxLength' => 255],
                            ],
                        ],
                    ],
                ],
            ],
        ] as $inventoryTool) {
            $definitions[] = [
                ...$base,
                'key' => $inventoryTool['key'],
                'title' => $inventoryTool['title'],
                'description' => $inventoryTool['description'].' Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => $inventoryTool['required'],
                    'properties' => $inventoryTool['properties'],
                ],
            ];
        }

        $definitions[] = [
            ...$base,
            'key' => 'operations.purchase.return.create',
            'title' => 'ثبت برگشت خرید',
            'description' => 'Return previously received purchase quantities to the supplier. This action records inventory return only; financial refunds and ledger entries are intentionally unavailable.',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['order_id', 'reason', 'items'],
                'properties' => [
                    'order_id' => ['type' => 'integer', 'minimum' => 1],
                    'reason' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 180],
                    'items' => [
                        'type' => 'array',
                        'minItems' => 1,
                        'maxItems' => 100,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['order_item_id', 'quantity'],
                            'properties' => [
                                'order_item_id' => ['type' => 'integer', 'minimum' => 1],
                                'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return $definitions;
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [, , $workspace] = $this->workspaceScope($trustedContext);
        $subject = trim((string) ($arguments['name'] ?? match ($toolKey) {
            'operations.purchase.draft.create' => 'پیش‌نویس خرید',
            'operations.sale.draft.create' => 'پیش‌نویس فروش',
            'operations.purchase.return.create' => 'برگشت خرید سفارش شماره '.(int) $arguments['order_id'],
            'operations.product.unit_conversion.set' => 'تبدیل واحد کالا شماره '.(int) $arguments['product_id'],
            'operations.party.status.set' => 'طرف تجاری شماره '.(int) $arguments['party_id'],
            'operations.category.status.set' => 'دسته‌بندی شماره '.(int) $arguments['category_id'],
            'operations.warehouse.status.set' => 'انبار شماره '.(int) $arguments['warehouse_id'],
            'operations.unit.status.set' => 'واحد شماره '.(int) $arguments['unit_id'],
            'operations.product.status.set' => 'کالا شماره '.(int) $arguments['product_id'],
            'operations.inventory.adjust.create' => 'اصلاح موجودی کالا شماره '.(int) $arguments['product_id'],
            'operations.inventory.transfer.create' => 'انتقال کالای شماره '.(int) $arguments['product_id'],
            'operations.inventory.stocktake.record' => 'انبارگردانی انبار شماره '.(int) $arguments['warehouse_id'],
            'operations.purchase.return.create' => 'برگشت خرید سفارش شماره '.(int) $arguments['order_id'],
            default => '',
        }));

        if ($subject === '') {
            throw ValidationException::withMessages([
                'name' => 'نام مورد جدید الزامی است.',
            ]);
        }

        $summary = match ($toolKey) {
            'operations.party.create' => 'ثبت طرف تجاری «'.$subject.'» با نوع '.(string) $arguments['type'],
            'operations.unit.create' => 'ثبت واحد اندازه‌گیری «'.$subject.'» در گروه '.(string) $arguments['category'],
            'operations.category.create' => 'ثبت دسته‌بندی «'.$subject.'»',
            'operations.warehouse.create' => 'ثبت انبار «'.$subject.'»',
            'operations.product.create' => 'ثبت '.(($arguments['type'] ?? null) === 'service' ? 'خدمت' : 'کالا').' «'.$subject.'»',
            'operations.purchase.draft.create' => 'ایجاد پیش‌نویس خرید با '.count($arguments['items']).' ردیف در انبار شماره '.(int) $arguments['warehouse_id'],
            'operations.sale.draft.create' => 'ایجاد پیش‌نویس فروش با '.count($arguments['items']).' ردیف در انبار شماره '.(int) $arguments['warehouse_id'],
            'operations.purchase.return.create' => 'ثبت برگشت '.count($arguments['items']).' ردیف از سفارش خرید شماره '.(int) $arguments['order_id'].'؛ بدون ثبت بازپرداخت مالی',
            'operations.party.status.set' => 'تغییر وضعیت طرف تجاری شماره '.(int) $arguments['party_id'].' به '.$arguments['status'],
            'operations.category.status.set' => 'تغییر وضعیت دسته‌بندی شماره '.(int) $arguments['category_id'].' به '.$arguments['status'],
            'operations.warehouse.status.set' => 'تغییر وضعیت انبار شماره '.(int) $arguments['warehouse_id'].' به '.$arguments['status'],
            'operations.unit.status.set' => 'تغییر وضعیت واحد شماره '.(int) $arguments['unit_id'].' به '.$arguments['status'],
            'operations.product.status.set' => 'تغییر وضعیت کالا شماره '.(int) $arguments['product_id'].' به '.$arguments['status'],
            'operations.product.unit_conversion.set' => 'تعریف ضریب تبدیل برای کالا شماره '.(int) $arguments['product_id'].' از واحد شماره '.(int) $arguments['from_unit_id'].' ('.$arguments['purpose'].')',
            'operations.party.update' => 'ویرایش طرف تجاری شماره '.(int) $arguments['party_id'].' به «'.$subject.'»',
            'operations.unit.update' => 'ویرایش واحد اندازه‌گیری شماره '.(int) $arguments['unit_id'].' به «'.$subject.'»',
            'operations.product.update' => 'ویرایش کالا شماره '.(int) $arguments['product_id'].' به «'.$subject.'»',
            'operations.category.update' => 'ویرایش دسته‌بندی شماره '.(int) $arguments['category_id'].' به «'.$subject.'»',
            'operations.warehouse.update' => 'ویرایش انبار شماره '.(int) $arguments['warehouse_id'].' به «'.$subject.'»',
            'operations.inventory.adjust.create' => 'اصلاح موجودی کالا شماره '.(int) $arguments['product_id'].' در انبار شماره '.(int) $arguments['warehouse_id'].'؛ جهت: '.$arguments['direction'],
            'operations.inventory.transfer.create' => 'انتقال '.(string) $arguments['quantity'].' واحد از انبار '.(int) $arguments['from_warehouse_id'].' به انبار '.(int) $arguments['to_warehouse_id'],
            'operations.inventory.stocktake.record' => 'ثبت شمارش '.count($arguments['items']).' قلم در انبار شماره '.(int) $arguments['warehouse_id'],
            default => throw new AuthorizationException('The requested operations action is unavailable.'),
        };

        return [
            'operation' => $toolKey,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
            'summary' => mb_substr($summary, 0, 400, 'UTF-8'),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->workspaceScope($trustedContext);
        $workspaceId = (int) $workspace->getKey();

        $recordId = match ($toolKey) {
            'operations.party.create' => $this->operations->storeParty($workspaceId, $actor, $arguments),
            'operations.unit.create' => $this->operations->storeUnit($workspaceId, $actor, $arguments),
            'operations.category.create' => $this->operations->storeCategory($workspaceId, $actor, (string) $arguments['name']),
            'operations.warehouse.create' => $this->operations->storeWarehouse($workspaceId, $actor, $arguments),
            'operations.product.create' => $this->operations->storeProduct(
                $workspaceId,
                $actor,
                [...$arguments, 'idempotency_key' => $this->actionIdempotencyKey($trustedContext)],
            ),
            'operations.purchase.draft.create' => $this->operations->createPurchase(
                $workspaceId,
                $actor,
                [...$arguments, 'idempotency_key' => $this->actionIdempotencyKey($trustedContext)],
            ),
            'operations.sale.draft.create' => $this->operations->createSale(
                $workspaceId,
                $actor,
                [...$arguments, 'idempotency_key' => $this->actionIdempotencyKey($trustedContext)],
            ),
            'operations.party.update' => (function () use ($workspaceId, $actor, $arguments, $trustedContext): int {
                $this->operations->updateParty($workspaceId, (int) $arguments['party_id'], $actor, [...$arguments, 'idempotency_key' => $this->actionIdempotencyKey($trustedContext)]);

                return (int) $arguments['party_id'];
            })(),
            'operations.unit.update' => (function () use ($workspaceId, $actor, $arguments): int {
                $this->operations->updateUnit($workspaceId, (int) $arguments['unit_id'], $actor, $arguments);

                return (int) $arguments['unit_id'];
            })(),
            'operations.product.update' => (function () use ($workspaceId, $actor, $arguments, $trustedContext): int {
                $this->operations->updateProduct($workspaceId, (int) $arguments['product_id'], $actor, [...$arguments, 'idempotency_key' => $this->actionIdempotencyKey($trustedContext)]);

                return (int) $arguments['product_id'];
            })(),
            'operations.product.unit_conversion.set' => $this->operations->storeProductUnitConversion($workspaceId, (int) $arguments['product_id'], $actor, $arguments),
            'operations.category.update' => (function () use ($workspaceId, $actor, $arguments): int {
                $this->operations->updateCategory($workspaceId, (int) $arguments['category_id'], $actor, (string) $arguments['name']);

                return (int) $arguments['category_id'];
            })(),
            'operations.warehouse.update' => (function () use ($workspaceId, $actor, $arguments): int {
                $this->operations->updateWarehouse($workspaceId, (int) $arguments['warehouse_id'], $actor, $arguments);

                return (int) $arguments['warehouse_id'];
            })(),
            'operations.party.status.set' => (function () use ($workspaceId, $actor, $arguments): int {
                $this->operations->setPartyStatus($workspaceId, (int) $arguments['party_id'], $actor, (string) $arguments['status']);

                return (int) $arguments['party_id'];
            })(),
            'operations.category.status.set' => (function () use ($workspaceId, $actor, $arguments): int {
                $this->operations->setCategoryStatus($workspaceId, (int) $arguments['category_id'], $actor, (string) $arguments['status']);

                return (int) $arguments['category_id'];
            })(),
            'operations.warehouse.status.set' => (function () use ($workspaceId, $actor, $arguments): int {
                $this->operations->setWarehouseStatus($workspaceId, (int) $arguments['warehouse_id'], $actor, (string) $arguments['status']);

                return (int) $arguments['warehouse_id'];
            })(),
            'operations.unit.status.set' => (function () use ($workspaceId, $actor, $arguments): int {
                $this->operations->setUnitStatus($workspaceId, (int) $arguments['unit_id'], $actor, (string) $arguments['status']);

                return (int) $arguments['unit_id'];
            })(),
            'operations.product.status.set' => (function () use ($workspaceId, $actor, $arguments): int {
                $this->operations->setProductStatus($workspaceId, (int) $arguments['product_id'], $actor, (string) $arguments['status']);

                return (int) $arguments['product_id'];
            })(),
            'operations.inventory.adjust.create' => (function () use ($workspaceId, $actor, $arguments, $trustedContext): int {
                $this->operations->adjustInventory($workspaceId, $actor, [...$arguments, 'idempotency_key' => $this->actionIdempotencyKey($trustedContext)]);

                return (int) $arguments['product_id'];
            })(),
            'operations.inventory.transfer.create' => $this->operations->transferInventory($workspaceId, $actor, [...$arguments, 'idempotency_key' => $this->actionIdempotencyKey($trustedContext)]),
            'operations.inventory.stocktake.record' => $this->operations->recordStocktake($workspaceId, $actor, [...$arguments, 'idempotency_key' => $this->actionIdempotencyKey($trustedContext)]),
            'operations.purchase.return.create' => (function () use ($workspaceId, $actor, $arguments, $trustedContext, $tenant): int {
                $idempotencyKey = $this->actionIdempotencyKey($trustedContext);
                $existingId = DB::table('operations_purchase_returns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspaceId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->value('id');

                if ($existingId !== null) {
                    return (int) $existingId;
                }

                $this->operations->returnPurchase($workspaceId, (int) $arguments['order_id'], $actor, [
                    ...$arguments,
                    'idempotency_key' => $idempotencyKey,
                ]);

                return (int) DB::table('operations_purchase_returns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspaceId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->value('id');
            })(),
            default => throw new AuthorizationException('The requested operations action is unavailable.'),
        };

        $kind = match ($toolKey) {
            'operations.party.create' => 'party',
            'operations.unit.create' => 'unit',
            'operations.category.create' => 'category',
            'operations.warehouse.create' => 'warehouse',
            'operations.product.create' => 'product',
            'operations.purchase.draft.create' => 'purchase_order',
            'operations.sale.draft.create' => 'sale_order',
            'operations.product.unit_conversion.set' => 'product_unit_conversion',
            'operations.party.update' => 'party',
            'operations.unit.update' => 'unit',
            'operations.product.update' => 'product',
            'operations.category.update' => 'category',
            'operations.warehouse.update' => 'warehouse',
            'operations.party.status.set' => 'party',
            'operations.category.status.set' => 'category',
            'operations.warehouse.status.set' => 'warehouse',
            'operations.unit.status.set' => 'unit',
            'operations.product.status.set' => 'product',
            'operations.inventory.adjust.create' => 'inventory_adjustment',
            'operations.inventory.transfer.create' => 'inventory_transfer',
            'operations.inventory.stocktake.record' => 'stocktake',
            'operations.purchase.return.create' => 'purchase_return',
            default => throw new AuthorizationException('The requested operations action is unavailable.'),
        };

        $name = trim((string) ($arguments['name'] ?? match ($toolKey) {
            'operations.purchase.draft.create' => 'پیش‌نویس خرید',
            'operations.sale.draft.create' => 'پیش‌نویس فروش',
            'operations.product.unit_conversion.set' => 'تبدیل واحد کالا شماره '.(int) $arguments['product_id'],
            'operations.party.status.set' => 'طرف تجاری شماره '.(int) $arguments['party_id'],
            'operations.category.status.set' => 'دسته‌بندی شماره '.(int) $arguments['category_id'],
            'operations.warehouse.status.set' => 'انبار شماره '.(int) $arguments['warehouse_id'],
            'operations.unit.status.set' => 'واحد شماره '.(int) $arguments['unit_id'],
            'operations.product.status.set' => 'کالا شماره '.(int) $arguments['product_id'],
            'operations.inventory.adjust.create' => 'اصلاح موجودی کالا شماره '.(int) $arguments['product_id'],
            'operations.inventory.transfer.create' => 'انتقال کالای شماره '.(int) $arguments['product_id'],
            'operations.inventory.stocktake.record' => 'انبارگردانی انبار شماره '.(int) $arguments['warehouse_id'],
            default => '',
        }));

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr($name, 0, 180, 'UTF-8'),
            'kind' => $kind,
            'status' => str_ends_with($toolKey, '.draft.create') ? 'draft_created' : ((str_ends_with($toolKey, '.status.set') || str_ends_with($toolKey, '.update')) ? 'updated' : 'created'),
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (
            ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
        ) {
            throw new AuthorizationException('A writable active business workspace context is required.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext */
    private function actionIdempotencyKey(array $trustedContext): string
    {
        $publicId = $trustedContext['action_public_id'] ?? null;

        if (! is_string($publicId) || preg_match('/^[0-9a-f-]{36}$/i', $publicId) !== 1) {
            throw new AuthorizationException('A trusted action identity is required for write execution.');
        }

        return 'ai-action:'.$publicId;
    }

    /** @return array<string, mixed> */
    private function previewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'subject_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 80],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'subject_name' => ['type' => 'string', 'maxLength' => 180],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function outputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'kind', 'status'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 180],
                'kind' => ['type' => 'string', 'enum' => ['party', 'unit', 'product', 'category', 'warehouse', 'purchase_order', 'sale_order', 'product_unit_conversion', 'inventory_adjustment', 'inventory_transfer', 'stocktake', 'purchase_return']],
                'status' => ['type' => 'string', 'enum' => ['created', 'draft_created', 'updated']],
            ],
        ];
    }
}
