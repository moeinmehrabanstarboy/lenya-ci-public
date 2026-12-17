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

        return [
            [
                ...$base,
                'key' => 'operations.party.create',
                'title' => 'ثبت طرف تجاری',
                'description' => 'Create a customer, supplier or combined business party in the active operations workspace. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'type'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                        'type' => ['type' => 'string', 'enum' => ['customer', 'supplier', 'both']],
                        'phone' => ['type' => 'string', 'maxLength' => 40],
                        'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 190],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'operations.category.create',
                'title' => 'ثبت دسته‌بندی عملیات',
                'description' => 'Create a category in the active operations workspace. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'operations.warehouse.create',
                'title' => 'ثبت انبار',
                'description' => 'Create a warehouse in the active operations workspace and optionally scope it to an accessible branch. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'operations.unit.create',
                'title' => 'ثبت واحد اندازه‌گیری',
                'description' => 'Create a measurement unit in the active operations workspace. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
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
            ],
            [
                ...$base,
                'key' => 'operations.purchase.draft.create',
                'title' => 'ایجاد پیش‌نویس خرید',
                'description' => 'Create a non-final purchase draft in the active workspace. This never receives stock or posts financial entries. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['warehouse_id', 'currency', 'items'],
                    'properties' => [
                        'warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                        'party_id' => ['type' => 'integer', 'minimum' => 1],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Za-z]{3}
                'title' => 'ثبت کالا یا خدمت',
                'description' => 'Create a product or service in the active operations workspace. The server supplies the idempotency key and enforces product, unit and inventory rules. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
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
            ],
        ];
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
        [$actor, , $workspace] = $this->workspaceScope($trustedContext);
        $workspaceId = (int) $workspace->getKey();

        $recordId = match ($toolKey) {
            'operations.party.create' => $this->operations->storeParty($workspaceId, $actor, $arguments),
            'operations.unit.create' => $this->operations->storeUnit($workspaceId, $actor, $arguments),
            'operations.category.create' => $this->operations->storeCategory($workspaceId, $actor, (string) $arguments['name']),
            'operations.warehouse.create' => $this->operations->storeWarehouse($workspaceId, $actor, $arguments),
            'operations.purchase.draft.create' => $this->operations->createPurchase(
                $workspaceId,
                $actor,
                [
                    ...$arguments,
                    'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
                ],
            ),
            'operations.sale.draft.create' => $this->operations->createSale(
                $workspaceId,
                $actor,
                [
                    ...$arguments,
                    'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
                ],
            ),
            'operations.product.create' => $this->operations->storeProduct(
                $workspaceId,
                $actor,
                [
                    ...$arguments,
                    'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
                ],
            ),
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
            default => throw new AuthorizationException('The requested operations action is unavailable.'),
        };

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr(trim((string) $arguments['name']), 0, 180, 'UTF-8'),
            'kind' => $kind,
            'status' => str_ends_with($toolKey, '.draft.create') ? 'draft_created' : 'created',
        ];
    }

    /** @param array<string, mixed> $trustedContext
     *  @return array{0: User, 1: Tenant, 2: Workspace}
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
                'kind' => ['type' => 'string', 'enum' => ['party', 'unit', 'product', 'category', 'warehouse', 'purchase_order', 'sale_order']],
                'status' => ['type' => 'string', 'enum' => ['created', 'draft_created']],
            ],
        ];
    }
}
],
                        'items' => [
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
                        ],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'operations.sale.draft.create',
                'title' => 'ایجاد پیش‌نویس فروش',
                'description' => 'Create a non-final sales draft in the active workspace. This does not post stock, reserve inventory or settle payment. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['warehouse_id', 'currency', 'items'],
                    'properties' => [
                        'warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                        'party_id' => ['type' => 'integer', 'minimum' => 1],
                        'price_list_id' => ['type' => 'integer', 'minimum' => 1],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Za-z]{3}
                'title' => 'ثبت کالا یا خدمت',
                'description' => 'Create a product or service in the active operations workspace. The server supplies the idempotency key and enforces product, unit and inventory rules. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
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
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [, , $workspace] = $this->workspaceScope($trustedContext);
        $subject = trim((string) ($arguments['name'] ?? ''));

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
        [$actor, , $workspace] = $this->workspaceScope($trustedContext);
        $workspaceId = (int) $workspace->getKey();

        $recordId = match ($toolKey) {
            'operations.party.create' => $this->operations->storeParty($workspaceId, $actor, $arguments),
            'operations.unit.create' => $this->operations->storeUnit($workspaceId, $actor, $arguments),
            'operations.category.create' => $this->operations->storeCategory($workspaceId, $actor, (string) $arguments['name']),
            'operations.warehouse.create' => $this->operations->storeWarehouse($workspaceId, $actor, $arguments),
            'operations.product.create' => $this->operations->storeProduct(
                $workspaceId,
                $actor,
                [
                    ...$arguments,
                    'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
                ],
            ),
            default => throw new AuthorizationException('The requested operations action is unavailable.'),
        };

        $kind = match ($toolKey) {
            'operations.party.create' => 'party',
            'operations.unit.create' => 'unit',
            'operations.category.create' => 'category',
            'operations.warehouse.create' => 'warehouse',
            'operations.product.create' => 'product',
            default => throw new AuthorizationException('The requested operations action is unavailable.'),
        };

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr(trim((string) $arguments['name']), 0, 180, 'UTF-8'),
            'kind' => $kind,
            'status' => 'created',
        ];
    }

    /** @param array<string, mixed> $trustedContext
     *  @return array{0: User, 1: Tenant, 2: Workspace}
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
                'kind' => ['type' => 'string', 'enum' => ['party', 'unit', 'product', 'category', 'warehouse']],
                'status' => ['type' => 'string', 'enum' => ['created']],
            ],
        ];
    }
}
],
                        'items' => [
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
                        ],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'operations.product.create',
                'title' => 'ثبت کالا یا خدمت',
                'description' => 'Create a product or service in the active operations workspace. The server supplies the idempotency key and enforces product, unit and inventory rules. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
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
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [, , $workspace] = $this->workspaceScope($trustedContext);
        $subject = trim((string) ($arguments['name'] ?? ''));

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
        [$actor, , $workspace] = $this->workspaceScope($trustedContext);
        $workspaceId = (int) $workspace->getKey();

        $recordId = match ($toolKey) {
            'operations.party.create' => $this->operations->storeParty($workspaceId, $actor, $arguments),
            'operations.unit.create' => $this->operations->storeUnit($workspaceId, $actor, $arguments),
            'operations.category.create' => $this->operations->storeCategory($workspaceId, $actor, (string) $arguments['name']),
            'operations.warehouse.create' => $this->operations->storeWarehouse($workspaceId, $actor, $arguments),
            'operations.product.create' => $this->operations->storeProduct(
                $workspaceId,
                $actor,
                [
                    ...$arguments,
                    'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
                ],
            ),
            default => throw new AuthorizationException('The requested operations action is unavailable.'),
        };

        $kind = match ($toolKey) {
            'operations.party.create' => 'party',
            'operations.unit.create' => 'unit',
            'operations.category.create' => 'category',
            'operations.warehouse.create' => 'warehouse',
            'operations.product.create' => 'product',
            default => throw new AuthorizationException('The requested operations action is unavailable.'),
        };

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr(trim((string) $arguments['name']), 0, 180, 'UTF-8'),
            'kind' => $kind,
            'status' => 'created',
        ];
    }

    /** @param array<string, mixed> $trustedContext
     *  @return array{0: User, 1: Tenant, 2: Workspace}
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
                'kind' => ['type' => 'string', 'enum' => ['party', 'unit', 'product', 'category', 'warehouse']],
                'status' => ['type' => 'string', 'enum' => ['created']],
            ],
        ];
    }
}
