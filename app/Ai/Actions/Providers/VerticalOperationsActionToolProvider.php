<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Gaming\GamingCenterService;
use App\Services\Hospitality\HospitalityService;
use App\Services\Restaurant\RestaurantService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class VerticalOperationsActionToolProvider implements ExecutableAiToolProvider
{
    /** @var array<string, array{module:string,permission:string,service:string,title:string}> */
    private const TOOLS = [
        'hospitality.room_type.create' => ['module' => 'hospitality', 'permission' => 'hospitality.manage', 'service' => 'hospitality', 'title' => 'ایجاد نوع اتاق'],
        'hospitality.room.create' => ['module' => 'hospitality', 'permission' => 'hospitality.manage', 'service' => 'hospitality', 'title' => 'ایجاد اتاق'],
        'hospitality.housekeeping.task.create' => ['module' => 'hospitality', 'permission' => 'hospitality.manage', 'service' => 'hospitality', 'title' => 'ایجاد وظیفه خانه‌داری'],
        'restaurant.dining_area.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد سالن رستوران'],
        'restaurant.dining_table.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد میز رستوران'],
        'gaming.station.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد ایستگاه بازی'],
    ];

    public function __construct(
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly HospitalityService $hospitality,
        private readonly RestaurantService $restaurant,
        private readonly GamingCenterService $gaming,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        $scope = $this->workspaceScope($trustedContext);
        if ($scope === null) {
            return [];
        }

        [$actor, , $workspace] = $scope;
        $definitions = [];
        foreach (self::TOOLS as $key => $tool) {
            try {
                $this->profileAccess->assertSupportsModule($workspace, $tool['module']);
                if ($this->branchId($tool['service'], (int) $workspace->getKey(), $actor) === null) {
                    continue;
                }
            } catch (AuthorizationException|ModelNotFoundException|HttpExceptionInterface) {
                continue;
            }

            $definitions[] = [
                'key' => $key,
                'version' => '1.0.0',
                'title' => $tool['title'],
                'description' => 'Create a scoped operational record through the existing '.$tool['module'].' domain service. Requires explicit preview and approval; branch and workspace authorization are rechecked at execution.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => [$tool['permission']],
                'scope' => 'workspace',
                'sensitivity' => 'business_write',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => $this->inputSchema($key),
                'preview_schema' => $this->previewSchema(),
                'output_schema' => $this->outputSchema(),
            ];
        }

        return $definitions;
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        $tool = self::TOOLS[$toolKey] ?? null;
        if ($tool === null) {
            throw new AuthorizationException('The requested vertical action is unavailable.');
        }

        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, $tool['module']);
        $branchId = $this->branchId($tool['service'], (int) $workspace->getKey(), $actor);
        if ($branchId === null) {
            throw new AuthorizationException('An accessible active branch is required.');
        }

        $subject = match ($toolKey) {
            'hospitality.room_type.create' => (string) $arguments['name'],
            'hospitality.room.create' => (string) $arguments['room_number'],
            'hospitality.housekeeping.task.create' => (string) $arguments['title'],
            'restaurant.dining_area.create' => (string) $arguments['name'],
            'restaurant.dining_table.create' => (string) $arguments['table_number'],
            'gaming.station.create' => (string) $arguments['name'],
            default => '',
        };
        $subject = trim($subject);
        if ($subject === '') {
            throw ValidationException::withMessages(['name' => 'عنوان رکورد الزامی است.']);
        }

        return [
            'operation' => $toolKey,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
            'summary' => mb_substr($tool['title'].' «'.$subject.'» در شعبه شماره '.$branchId, 0, 400, 'UTF-8'),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        $tool = self::TOOLS[$toolKey] ?? null;
        if ($tool === null) {
            throw new AuthorizationException('The requested vertical action is unavailable.');
        }

        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $workspaceId = (int) $workspace->getKey();
        $this->profileAccess->assertSupportsModule($workspace, $tool['module']);
        $branchId = $this->branchId($tool['service'], $workspaceId, $actor);
        if ($branchId === null) {
            throw new AuthorizationException('An accessible active branch is required.');
        }

        $key = $this->actionIdempotencyKey($trustedContext);
        $recordId = match ($toolKey) {
            'hospitality.room_type.create' => $this->hospitality->createRoomType($workspaceId, $branchId, $actor, $arguments),
            'hospitality.room.create' => $this->hospitality->createRoom($workspaceId, $branchId, $actor, $arguments),
            'hospitality.housekeeping.task.create' => $this->hospitality->createHousekeepingTask($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'restaurant.dining_area.create' => $this->restaurant->createDiningArea($workspaceId, $branchId, $actor, (string) $arguments['name']),
            'restaurant.dining_table.create' => $this->restaurant->createDiningTable($workspaceId, $branchId, $actor, (int) $arguments['area_id'], (string) $arguments['table_number'], (int) $arguments['capacity']),
            'gaming.station.create' => $this->gaming->createStation($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            default => throw new AuthorizationException('The requested vertical action is unavailable.'),
        };

        $name = match ($toolKey) {
            'hospitality.room_type.create', 'restaurant.dining_area.create', 'gaming.station.create' => (string) $arguments['name'],
            'hospitality.room.create' => (string) $arguments['room_number'],
            'hospitality.housekeeping.task.create' => (string) $arguments['title'],
            'restaurant.dining_table.create' => (string) $arguments['table_number'],
            default => '',
        };

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr(trim($name), 0, 180, 'UTF-8'),
            'kind' => $tool['module'],
            'status' => 'created',
        ];
    }

    /** @return array<string, mixed> */
    private function inputSchema(string $key): array
    {
        $schemas = [
            'hospitality.room_type.create' => [
                'required' => ['name', 'capacity'],
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'capacity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 300],
                    'description' => ['type' => 'string', 'maxLength' => 1000],
                    'bed_configuration' => ['type' => 'string', 'maxLength' => 255],
                    'amenities' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'string', 'maxLength' => 80]],
                ],
            ],
            'hospitality.room.create' => [
                'required' => ['room_type_id', 'room_number'],
                'properties' => [
                    'room_type_id' => ['type' => 'integer', 'minimum' => 1],
                    'room_number' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 40],
                    'floor' => ['type' => 'string', 'maxLength' => 40],
                    'internal_note' => ['type' => 'string', 'maxLength' => 1000],
                ],
            ],
            'hospitality.housekeeping.task.create' => [
                'required' => ['room_id', 'task_type', 'priority', 'title'],
                'properties' => [
                    'room_id' => ['type' => 'integer', 'minimum' => 1],
                    'task_type' => ['type' => 'string', 'enum' => ['cleaning', 'maintenance']],
                    'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high', 'urgent']],
                    'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                    'description' => ['type' => 'string', 'maxLength' => 2000],
                ],
            ],
            'restaurant.dining_area.create' => [
                'required' => ['name'],
                'properties' => ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120]],
            ],
            'restaurant.dining_table.create' => [
                'required' => ['area_id', 'table_number', 'capacity'],
                'properties' => [
                    'area_id' => ['type' => 'integer', 'minimum' => 1],
                    'table_number' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 40],
                    'capacity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                ],
            ],
            'gaming.station.create' => [
                'required' => ['name', 'device_type', 'capacity'],
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'device_type' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{1,39}$'],
                    'capacity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                ],
            ],
        ];

        $schema = $schemas[$key] ?? throw new AuthorizationException('The requested vertical action is unavailable.');

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => $schema['required'],
            'properties' => $schema['properties'],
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

    private function branchId(string $service, int $workspaceId, User $actor): ?int
    {
        $id = match ($service) {
            'hospitality' => $this->hospitality->workspaceEntryBranchId($workspaceId, $actor),
            'restaurant' => $this->restaurant->workspaceEntryBranchId($workspaceId, $actor),
            'gaming' => $this->gaming->workspaceEntryBranchId($workspaceId, $actor),
            default => null,
        };

        return $id === null ? null : (int) $id;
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
                'operation' => ['type' => 'string', 'maxLength' => 100],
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
                'kind' => ['type' => 'string', 'enum' => ['hospitality', 'restaurant', 'gaming']],
                'status' => ['type' => 'string', 'enum' => ['created']],
            ],
        ];
    }
}
