<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Actions\ToolPermissionGuard;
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
    private const TITLES = [
        'manufacturing.work_center.create' => 'ایجاد مرکز تولید',
        'manufacturing.work_station.create' => 'ایجاد ایستگاه کاری',
        'manufacturing.bom.draft.create' => 'ایجاد پیش‌نویس فرمول ساخت',
        'manufacturing.production_order.draft.create' => 'ایجاد پیش‌نویس سفارش تولید',
    ];

    public function __construct(
        private readonly ManufacturingService $manufacturing,
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly ToolPermissionGuard $permissionGuard,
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

        $definitions = [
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
        ];

        if ($trustedContext === []) {
            return $definitions;
        }

        return array_values(array_filter(
            $definitions,
            fn (array $definition): bool => $this->permissionGuard->allows($definition, $trustedContext),
        ));
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if (! isset(self::TITLES[$toolKey])) {
            throw new AuthorizationException('The requested manufacturing action is unavailable.');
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
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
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
                'kind' => ['type' => 'string', 'enum' => ['work_center', 'work_station', 'bom', 'production_order']],
                'status' => ['type' => 'string', 'enum' => ['created', 'draft_created', 'planned']],
            ],
        ];
    }
}
