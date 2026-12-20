<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Manufacturing\ManufacturingService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final class ManufacturingActionToolProvider implements ExecutableAiToolProvider
{
    private const PRODUCTION_ORDER_ACTION_KEYS = [
        'manufacturing.production_order.schedule',
        'manufacturing.production_order.materials.reserve',
        'manufacturing.production_order.transition',
        'manufacturing.production_order.complete',
        'manufacturing.production_order.material.consume',
        'manufacturing.production_order.output.record',
        'manufacturing.production_order.operation.transition',
    ];

    private const TITLES = [
        'manufacturing.work_center.create' => 'ایجاد مرکز تولید',
        'manufacturing.work_station.create' => 'ایجاد ایستگاه کاری',
        'manufacturing.bom.draft.create' => 'ایجاد پیش‌نویس فرمول ساخت',
        'manufacturing.production_order.draft.create' => 'ایجاد پیش‌نویس سفارش تولید',
        'manufacturing.production_order.schedule' => 'زمان‌بندی سفارش تولید',
        'manufacturing.production_order.materials.reserve' => 'رزرو مواد اولیه سفارش تولید',
        'manufacturing.production_order.transition' => 'تغییر وضعیت سفارش تولید',
        'manufacturing.production_order.complete' => 'تکمیل سفارش تولید',
        'manufacturing.production_order.material.consume' => 'ثبت مصرف مواد اولیه',
        'manufacturing.production_order.output.record' => 'ثبت خروجی تولید',
        'manufacturing.production_order.operation.transition' => 'تغییر وضعیت مرحله تولید',
        'manufacturing.bom.operation.draft.create' => 'افزودن مرحله به پیش‌نویس فرمول ساخت',
    ];

    public function __construct(
        private readonly ManufacturingService $manufacturing,
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly WorkspaceProfileAccess $profileAccess,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== [] && $this->workspaceScope($trustedContext) === null) {
            return [];
        }

        if ($trustedContext !== []) {
            [, , $workspace] = $this->workspaceScope($trustedContext);
            try {
                $this->profileAccess->assertSupportsModule($workspace, 'manufacturing');
            } catch (AuthorizationException) {
                return [];
            }
        }

        $base = [
            'version' => '1.0.0',
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['manufacturing.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'business_write',
            'requires_approval' => true,
            'timeout_ms' => 20_000,
            'rate_limit_per_minute' => 4,
            'idempotency' => 'required',
            'preview_schema' => $this->previewSchema(),
            'output_schema' => $this->outputSchema(),
        ];

        return [
            [
                ...$base,
                'key' => 'manufacturing.work_center.create',
                'title' => self::TITLES['manufacturing.work_center.create'],
                'description' => 'Create a manufacturing work center. Branch membership, manager-only workspace-wide scope, and shift-capacity constraints are rechecked by the domain service.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160],
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                        'minutes_per_shift' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                        'shifts_per_day' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 4],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'manufacturing.work_station.create',
                'title' => self::TITLES['manufacturing.work_station.create'],
                'description' => 'Create a work station under an active authorized work center. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['center_id', 'name'],
                    'properties' => [
                        'center_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'manufacturing.bom.draft.create',
                'title' => self::TITLES['manufacturing.bom.draft.create'],
                'description' => 'Create a draft bill of materials. It does not approve the BOM, reserve materials, consume stock, or create production output.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['product_id', 'items'],
                    'properties' => [
                        'product_id' => ['type' => 'integer', 'minimum' => 1],
                        'output_quantity' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'yield_percent' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}(?:\\.[0-9]{1,4})?$'],
                        'allowed_scrap_percent' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}(?:\\.[0-9]{1,4})?$'],
                        'valid_from' => ['type' => 'string', 'format' => 'date'],
                        'valid_until' => ['type' => 'string', 'format' => 'date'],
                        'notes' => ['type' => 'string', 'maxLength' => 3000],
                        'items' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['product_id', 'quantity'],
                                'properties' => [
                                    'product_id' => ['type' => 'integer', 'minimum' => 1],
                                    'unit_id' => ['type' => 'integer', 'minimum' => 1],
                                    'quantity' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                                    'scrap_percent' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}(?:\\.[0-9]{1,4})?$'],
                                    'supply_mode' => ['type' => 'string', 'enum' => ['stock', 'manufacture', 'explode']],
                                    'notes' => ['type' => 'string', 'maxLength' => 1000],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'manufacturing.production_order.draft.create',
                'title' => self::TITLES['manufacturing.production_order.draft.create'],
                'description' => 'Create a planned production order from an approved BOM and active warehouse. This does not reserve or consume materials and does not record output.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['product_id', 'bom_id', 'warehouse_id', 'planned_quantity'],
                    'properties' => [
                        'product_id' => ['type' => 'integer', 'minimum' => 1],
                        'bom_id' => ['type' => 'integer', 'minimum' => 1],
                        'warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                        'planned_quantity' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'work_center_id' => ['type' => 'integer', 'minimum' => 1],
                        'planned_start_on' => ['type' => 'string', 'format' => 'date'],
                        'planned_finish_on' => ['type' => 'string', 'format' => 'date'],
                        'alternatives' => [
                            'type' => 'object',
                            'maxProperties' => 100,
                            'additionalProperties' => ['type' => 'integer', 'minimum' => 1],
                        ],
                    ],
                ],
            ],
            ...$this->productionOrderActionDefinitions($base),
            ...$this->bomActionDefinitions($base),
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return list<array<string, mixed>>
     */
    private function bomActionDefinitions(array $base): array
    {
        return [[
            ...$base,
            'risk' => 'medium',
            'rate_limit_per_minute' => 3,
            'permissions' => ['manufacturing.view', 'manufacturing.manage'],
            'key' => 'manufacturing.bom.operation.draft.create',
            'title' => self::TITLES['manufacturing.bom.operation.draft.create'],
            'description' => 'Add one zero-rate operational step to an existing draft BOM. The BOM, active work center and optional station are revalidated in the authorized workspace; non-zero labor or overhead costing rates remain unavailable through this tool.',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['bom_id', 'work_center_id', 'name', 'standard_minutes'],
                'properties' => [
                    'bom_id' => ['type' => 'integer', 'minimum' => 1],
                    'work_center_id' => ['type' => 'integer', 'minimum' => 1],
                    'work_station_id' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160],
                    'standard_minutes' => ['type' => 'string', 'pattern' => '^[0-9]{1,8}(?:\\\\.[0-9]{1,4})?$'],
                ],
            ],
        ]];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return list<array<string, mixed>>
     */
    private function productionOrderActionDefinitions(array $base): array
    {
        $orderId = ['type' => 'integer', 'minimum' => 1];
        $decimal = ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'];
        $orderPermissions = ['manufacturing.view', 'manufacturing.manage'];
        $medium = [...$base, 'permissions' => $orderPermissions, 'risk' => 'medium', 'rate_limit_per_minute' => 3];
        $high = [...$base, 'permissions' => $orderPermissions, 'risk' => 'high', 'rate_limit_per_minute' => 2];
        $financeHigh = [...$high, 'permissions' => ['manufacturing.view', 'manufacturing.manage', 'finance.manage'], 'sensitivity' => 'production_finance_write'];

        return [
            [
                ...$medium,
                'key' => 'manufacturing.production_order.schedule',
                'title' => self::TITLES['manufacturing.production_order.schedule'],
                'description' => 'Plan or reschedule an authorized production order using the existing capacity-aware ManufacturingService scheduler. Every execution requires a fresh preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['order_id'],
                    'properties' => [
                        'order_id' => $orderId,
                        'start_on' => ['type' => 'string', 'format' => 'date'],
                        'start_time' => ['type' => 'string', 'pattern' => '^(?:[01][0-9]|2[0-3]):[0-5][0-9]$'],
                    ],
                ],
            ],
            [
                ...$medium,
                'key' => 'manufacturing.production_order.materials.reserve',
                'title' => self::TITLES['manufacturing.production_order.materials.reserve'],
                'description' => 'Reserve required raw materials for an authorized planned production order through the existing inventory reservation service. Physical stock and branch scope are rechecked on execution.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['order_id'],
                    'properties' => ['order_id' => $orderId],
                ],
            ],
            [
                ...$medium,
                'key' => 'manufacturing.production_order.transition',
                'title' => self::TITLES['manufacturing.production_order.transition'],
                'description' => 'Start, pause or resume a production order using ManufacturingService state guards. Starting requires the service-validated material reservations. Cancellation is not exposed.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['order_id', 'action'],
                    'properties' => [
                        'order_id' => $orderId,
                        'action' => ['type' => 'string', 'enum' => ['start', 'pause', 'resume']],
                    ],
                ],
            ],
            [
                ...$financeHigh,
                'key' => 'manufacturing.production_order.complete',
                'title' => self::TITLES['manufacturing.production_order.complete'],
                'description' => 'Complete a production order only after ManufacturingService verifies completed output, consumed materials and production operations. Requires manufacturing.manage and finance.manage because completion may close WIP variance.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['order_id'],
                    'properties' => [
                        'order_id' => $orderId,
                        'wip_variance_reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 255],
                    ],
                ],
            ],
            [
                ...$financeHigh,
                'key' => 'manufacturing.production_order.material.consume',
                'title' => self::TITLES['manufacturing.production_order.material.consume'],
                'description' => 'Record consumption of a reserved production material line through the existing inventory movement and WIP costing service. The material selector must come from this exact order detail read; requires finance.manage.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['order_id', 'material_id', 'quantity'],
                    'properties' => [
                        'order_id' => $orderId,
                        'material_id' => $orderId,
                        'quantity' => $decimal,
                        'scrap_quantity' => $decimal,
                    ],
                ],
            ],
            [
                ...$financeHigh,
                'key' => 'manufacturing.production_order.output.record',
                'title' => self::TITLES['manufacturing.production_order.output.record'],
                'description' => 'Record produced output using the existing inventory receipt and WIP capitalization logic. Only an in-progress order with a valid positive WIP balance can be posted; requires finance.manage.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['order_id', 'quantity'],
                    'properties' => [
                        'order_id' => $orderId,
                        'quantity' => $decimal,
                        'scrap_quantity' => $decimal,
                    ],
                ],
            ],
            [
                ...$medium,
                'key' => 'manufacturing.production_order.operation.transition',
                'title' => self::TITLES['manufacturing.production_order.operation.transition'],
                'description' => 'Start or complete one operation belonging to the selected in-progress production order. The operation selector must come from that order detail read; domain state checks are authoritative.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['order_id', 'operation_id', 'action'],
                    'properties' => [
                        'order_id' => $orderId,
                        'operation_id' => $orderId,
                        'action' => ['type' => 'string', 'enum' => ['start', 'complete']],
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
        if (! isset(self::TITLES[$toolKey])) {
            throw new AuthorizationException('The requested manufacturing action is unavailable.');
        }

        if ($toolKey === 'manufacturing.bom.operation.draft.create') {
            return $this->previewBomOperationAction($arguments, $trustedContext);
        }

        if (in_array($toolKey, self::PRODUCTION_ORDER_ACTION_KEYS, true)) {
            return $this->previewProductionOrderAction($toolKey, $arguments, $trustedContext);
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $subject = match ($toolKey) {
            'manufacturing.work_center.create' => 'مرکز تولید «'.(string) $arguments['name'].'»',
            'manufacturing.bom.draft.create' => 'فرمول ساخت محصول شماره '.(int) $arguments['product_id'],
            'manufacturing.work_station.create' => (string) $arguments['name'].' — مرکز شماره '.(int) $arguments['center_id'],
            'manufacturing.production_order.draft.create' => 'محصول شماره '.(int) $arguments['product_id'].' — تعداد '.(string) $arguments['planned_quantity'],
            default => '',
        };
        $subject = trim($subject);
        if ($subject === '') {
            throw ValidationException::withMessages(['arguments' => 'مشخصات عملیات تولید معتبر نیست.']);
        }

        return [
            'operation' => $toolKey,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
            'summary' => mb_substr(self::TITLES[$toolKey].' «'.$subject.'»', 0, 400, 'UTF-8'),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey === 'manufacturing.bom.operation.draft.create') {
            return $this->executeBomOperationAction($arguments, $trustedContext);
        }

        if (in_array($toolKey, self::PRODUCTION_ORDER_ACTION_KEYS, true)) {
            return $this->executeProductionOrderAction($toolKey, $arguments, $trustedContext);
        }

        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $workspaceId = (int) $workspace->getKey();
        $key = $this->actionIdempotencyKey($trustedContext);

        $recordId = match ($toolKey) {
            'manufacturing.work_center.create' => $this->manufacturing->storeWorkCenter($workspaceId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'manufacturing.work_station.create' => $this->manufacturing->storeWorkStation($workspaceId, (int) $arguments['center_id'], $actor, [...$arguments, 'idempotency_key' => $key]),
            'manufacturing.bom.draft.create' => $this->manufacturing->storeBom($workspaceId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'manufacturing.production_order.draft.create' => $this->manufacturing->createProductionOrder($workspaceId, $actor, [...$arguments, 'idempotency_key' => $key]),
            default => throw new AuthorizationException('The requested manufacturing action is unavailable.'),
        };

        $name = match ($toolKey) {
            'manufacturing.work_center.create', 'manufacturing.work_station.create' => (string) ($arguments['name'] ?? ''),
            'manufacturing.bom.draft.create' => 'فرمول محصول شماره '.(int) $arguments['product_id'],
            'manufacturing.production_order.draft.create' => 'سفارش تولید محصول شماره '.(int) $arguments['product_id'],
            default => '',
        };

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr(trim($name), 0, 180, 'UTF-8'),
            'kind' => str_contains($toolKey, 'work_center') ? 'work_center'
                : (str_contains($toolKey, 'work_station') ? 'work_station'
                    : (str_contains($toolKey, '.bom.') ? 'bom' : 'production_order')),
            'status' => str_contains($toolKey, '.bom.') ? 'draft_created' : (str_contains($toolKey, 'production_order') ? 'planned' : 'created'),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewBomOperationAction(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $workStationId = isset($arguments['work_station_id']) ? (int) $arguments['work_station_id'] : null;
        $context = $this->manufacturing->assistantBomOperationPreview(
            (int) $workspace->getKey(),
            (int) $arguments['bom_id'],
            (int) $arguments['work_center_id'],
            $workStationId,
            $actor,
        );

        $station = $context['work_station_name'] !== null
            ? '، ایستگاه «'.$context['work_station_name'].'»'
            : '';

        $subject = 'مرحله «'.trim((string) $arguments['name']).'» برای '.$context['product_name'];

        return [
            'operation' => 'manufacturing.bom.operation.draft.create',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
            'summary' => mb_substr(
                'افزودن مرحله با زمان استاندارد '.(string) $arguments['standard_minutes'].' دقیقه به '.$context['bom_name'].'، مرکز «'.$context['work_center_name'].'»'.$station.'؛ نرخ دستمزد و سربار صفر است و هیچ بهای مالی ثبت نمی‌شود.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeBomOperationAction(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $id = $this->manufacturing->addBomOperation(
            (int) $workspace->getKey(),
            $actor,
            (int) $arguments['bom_id'],
            [
                'work_center_id' => (int) $arguments['work_center_id'],
                'work_station_id' => isset($arguments['work_station_id']) ? (int) $arguments['work_station_id'] : null,
                'name' => $arguments['name'],
                'standard_minutes' => $arguments['standard_minutes'],
                'labor_rate' => '0.0000',
                'overhead_rate' => '0.0000',
                'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
            ],
        );

        return [
            'record_id' => $id,
            'name' => mb_substr(trim((string) $arguments['name']), 0, 180, 'UTF-8'),
            'kind' => 'bom_operation',
            'status' => 'draft_created',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewProductionOrderAction(string $toolKey, array $arguments, array $trustedContext): array
    {
        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $orderId = (int) ($arguments['order_id'] ?? 0);
        if ($orderId < 1) {
            throw ValidationException::withMessages(['order_id' => 'یک سفارش تولید معتبر انتخاب کنید.']);
        }

        $details = $this->manufacturing->orderDetails((int) $workspace->getKey(), $orderId, $trustedContext['user']);
        $order = $details['order'] ?? null;
        if (! is_object($order)) {
            throw ValidationException::withMessages(['order_id' => 'سفارش تولید در محدوده دسترسی فعلی یافت نشد.']);
        }

        $orderNumber = trim((string) ($order->order_number ?? ''));
        $productName = trim((string) ($order->product_name ?? ''));
        $orderLabel = $orderNumber.($productName !== '' ? ' — '.$productName : '');
        $currentStatus = trim((string) ($order->status ?? 'unknown'));
        $plannedQuantity = (string) ($order->planned_quantity ?? '0');
        $producedQuantity = (string) ($order->produced_quantity ?? '0');

        $subject = match ($toolKey) {
            'manufacturing.production_order.schedule' => 'زمان‌بندی '.$orderLabel.(
                filled($arguments['start_on'] ?? null) ? ' از '.$arguments['start_on'] : ' با تاریخ شروع ثبت‌شده'
            ).(filled($arguments['start_time'] ?? null) ? ' ساعت '.$arguments['start_time'] : ''),
            'manufacturing.production_order.materials.reserve' => 'رزرو مواد اولیه سفارش '.$orderLabel,
            'manufacturing.production_order.transition' => 'تغییر وضعیت سفارش '.$orderLabel.' به '.match ((string) $arguments['action']) {
                'start' => 'در حال اجرا',
                'pause' => 'متوقف',
                'resume' => 'در حال اجرا',
                default => 'وضعیت درخواستی',
            },
            'manufacturing.production_order.complete' => 'تکمیل سفارش '.$orderLabel,
            'manufacturing.production_order.material.consume' => $this->materialConsumptionSubject($details, $arguments, $orderLabel),
            'manufacturing.production_order.output.record' => 'ثبت خروجی '.(string) $arguments['quantity'].' برای '.$orderLabel,
            'manufacturing.production_order.operation.transition' => $this->operationTransitionSubject($details, $arguments, $orderLabel),
            default => throw new AuthorizationException('The requested manufacturing action is unavailable.'),
        };

        $summary = match ($toolKey) {
            'manufacturing.production_order.schedule' => 'وضعیت فعلی «'.$currentStatus.'» و نسخه برنامه '.(int) ($order->schedule_revision ?? 0).' است؛ ظرفیت و بازه‌های کاری هنگام اجرا دوباره اعتبارسنجی می‌شوند.',
            'manufacturing.production_order.materials.reserve' => 'رزرو '.count($details['materials'] ?? []).' ردیف مواد اولیه برای سفارش با وضعیت «'.$currentStatus.'»؛ موجودی فیزیکی و دسترسی انبار هنگام اجرا مجدداً بررسی می‌شود.',
            'manufacturing.production_order.transition' => 'وضعیت فعلی سفارش «'.$currentStatus.'» است. انتقال فقط در صورت مجاز بودن وضعیت فعلی توسط سرویس تولید اجرا می‌شود.',
            'manufacturing.production_order.complete' => 'وضعیت فعلی «'.$currentStatus.'»، مقدار برنامه‌ریزی‌شده '.$plannedQuantity.' و مقدار تولیدشده '.$producedQuantity.' است؛ تکمیل منوط به کنترل مصرف مواد، مراحل و مانده WIP است.',
            'manufacturing.production_order.material.consume' => 'مصرف مواد فقط برای سفارش در حال اجرا و تا سقف مقدار رزروشده و ضایعات مجاز فرمول ثبت می‌شود؛ بهای واقعی و WIP از سرویس موجود محاسبه می‌شوند.',
            'manufacturing.production_order.output.record' => 'وضعیت «'.$currentStatus.'»، مقدار برنامه‌ریزی‌شده '.$plannedQuantity.' و مقدار تولیدشده '.$producedQuantity.' است؛ انبار و مانده واقعی WIP هنگام اجرا کنترل می‌شوند.',
            'manufacturing.production_order.operation.transition' => 'وضعیت فعلی سفارش «'.$currentStatus.'» است؛ مرحله باید متعلق به همین سفارش و انتقال آن در منطق دامنه مجاز باشد.',
            default => '',
        };

        return [
            'operation' => $toolKey,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr(trim($subject), 0, 180, 'UTF-8'),
            'summary' => mb_substr(self::TITLES[$toolKey].' — '.$summary, 0, 400, 'UTF-8'),
        ];
    }

    /** @param array<string, mixed> $details
     * @param  array<string, mixed>  $arguments
     */
    private function materialConsumptionSubject(array $details, array $arguments, string $orderLabel): string
    {
        $materialId = (int) ($arguments['material_id'] ?? 0);
        $material = collect($details['materials'] ?? [])->first(
            static fn (object $row): bool => (int) ($row->id ?? 0) === $materialId,
        );
        if (! $material) {
            throw ValidationException::withMessages(['material_id' => 'ردیف ماده اولیه متعلق به همین سفارش را از جزئیات سفارش انتخاب کنید.']);
        }

        return 'مصرف '.(string) $arguments['quantity'].' از «'.trim((string) ($material->product_name ?? 'ماده اولیه')).'»؛ رزرو فعلی '.(string) ($material->reserved_quantity ?? '0').' در '.$orderLabel;
    }

    /** @param array<string, mixed> $details
     * @param  array<string, mixed>  $arguments
     */
    private function operationTransitionSubject(array $details, array $arguments, string $orderLabel): string
    {
        $operationId = (int) ($arguments['operation_id'] ?? 0);
        $operation = collect($details['operations'] ?? [])->first(
            static fn (object $row): bool => (int) ($row->id ?? 0) === $operationId,
        );
        if (! $operation) {
            throw ValidationException::withMessages(['operation_id' => 'مرحله عملیاتی متعلق به همین سفارش را از جزئیات سفارش انتخاب کنید.']);
        }

        $actionLabel = (string) $arguments['action'] === 'start' ? 'شروع' : 'تکمیل';

        return $actionLabel.' مرحله «'.trim((string) ($operation->name ?? 'عملیات تولید')).'» با وضعیت فعلی «'.trim((string) ($operation->status ?? 'نامشخص')).'» در '.$orderLabel;
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeProductionOrderAction(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $workspaceId = (int) $workspace->getKey();
        $orderId = (int) $arguments['order_id'];
        $key = $this->actionIdempotencyKey($trustedContext);
        $details = $this->manufacturing->orderDetails($workspaceId, $orderId, $actor);
        $order = $details['order'] ?? null;
        if (! is_object($order)) {
            throw new AuthorizationException('The selected production order is outside the authorized scope.');
        }

        $recordId = $orderId;
        $kind = 'production_order';
        $name = 'سفارش تولید '.trim((string) ($order->order_number ?? ''));
        $status = 'planned';

        switch ($toolKey) {
            case 'manufacturing.production_order.schedule':
                $data = ['idempotency_key' => $key];
                if (isset($arguments['start_on'])) {
                    $data['start_on'] = $arguments['start_on'];
                }
                if (isset($arguments['start_time'])) {
                    $data['start_time'] = $arguments['start_time'];
                }
                $this->manufacturing->planOrderSchedule($workspaceId, $orderId, $actor, $data);
                $status = 'scheduled';
                break;

            case 'manufacturing.production_order.materials.reserve':
                $this->manufacturing->reserveMaterials($workspaceId, $orderId, $actor, ['idempotency_key' => $key]);
                $status = 'reserved';
                break;

            case 'manufacturing.production_order.transition':
                $action = (string) $arguments['action'];
                $this->manufacturing->transitionOrder($workspaceId, $orderId, $actor, $action, ['idempotency_key' => $key]);
                $status = match ($action) {
                    'start' => 'in_progress',
                    'pause' => 'paused',
                    'resume' => 'in_progress',
                };
                break;

            case 'manufacturing.production_order.complete':
                $data = ['idempotency_key' => $key];
                if (isset($arguments['wip_variance_reason'])) {
                    $data['wip_variance_reason'] = $arguments['wip_variance_reason'];
                }
                $this->manufacturing->transitionOrder($workspaceId, $orderId, $actor, 'complete', $data);
                $status = 'completed';
                break;

            case 'manufacturing.production_order.material.consume':
                $recordId = $this->manufacturing->consumeMaterial(
                    $workspaceId,
                    $orderId,
                    (int) $arguments['material_id'],
                    $actor,
                    [
                        'quantity' => $arguments['quantity'],
                        'scrap_quantity' => $arguments['scrap_quantity'] ?? '0',
                        'idempotency_key' => $key,
                    ],
                );
                $kind = 'material_issue';
                $status = 'consumed';
                break;

            case 'manufacturing.production_order.output.record':
                $recordId = $this->manufacturing->recordOutput(
                    $workspaceId,
                    $orderId,
                    $actor,
                    [
                        'quantity' => $arguments['quantity'],
                        'scrap_quantity' => $arguments['scrap_quantity'] ?? '0',
                        'idempotency_key' => $key,
                    ],
                );
                $kind = 'production_output';
                $status = 'recorded';
                break;

            case 'manufacturing.production_order.operation.transition':
                $action = (string) $arguments['action'];
                $this->manufacturing->updateOperationStatus(
                    $workspaceId,
                    $orderId,
                    (int) $arguments['operation_id'],
                    $actor,
                    $action,
                    ['idempotency_key' => $key],
                );
                $recordId = (int) $arguments['operation_id'];
                $kind = 'production_operation';
                $status = $action === 'start' ? 'started' : 'completed';
                break;

            default:
                throw new AuthorizationException('The requested manufacturing action is unavailable.');
        }

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr(trim($name), 0, 180, 'UTF-8'),
            'kind' => $kind,
            'status' => $status,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (
            ($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->tenantContext->id() !== (int) $tenant->getKey()
            || $this->workspaceContext->id() !== (int) $workspace->getKey()
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
        ) {
            return null;
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active business workspace is required.');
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
                'operation' => ['type' => 'string', 'maxLength' => 120],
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
                'kind' => ['type' => 'string', 'enum' => ['work_center', 'work_station', 'bom', 'bom_operation', 'production_order', 'material_issue', 'production_output', 'production_operation']],
                'status' => ['type' => 'string', 'enum' => ['created', 'draft_created', 'planned', 'scheduled', 'reserved', 'in_progress', 'paused', 'completed', 'consumed', 'recorded', 'started']],
            ],
        ];
    }
}
