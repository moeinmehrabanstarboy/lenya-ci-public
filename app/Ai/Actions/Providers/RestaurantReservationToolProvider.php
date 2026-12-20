<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Actions\ToolPermissionGuard;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Restaurant\RestaurantService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class RestaurantReservationToolProvider implements ExecutableAiToolProvider
{
    private const READ = 'restaurant.reservations.read';

    private const CONFIRM = 'restaurant.reservation.confirm';

    private const ARRIVE = 'restaurant.reservation.arrive';

    public function __construct(
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly ToolPermissionGuard $permissionGuard,
        private readonly RestaurantService $restaurant,
    ) {}

    /**
     * @param  array<string, mixed>  $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== []) {
            $scope = $this->workspaceScope($trustedContext);

            if ($scope === null) {
                return [];
            }

            [$actor, , $workspace] = $scope;

            try {
                $this->profileAccess->assertSupportsModule($workspace, 'restaurant');

                if ($this->restaurant->workspaceEntryBranchId(
                    (int) $workspace->getKey(),
                    $actor,
                ) === null) {
                    return [];
                }
            } catch (AuthorizationException|ModelNotFoundException|HttpExceptionInterface) {
                return [];
            }
        }

        $definitions = [
            $this->readDefinition(),
            $this->confirmDefinition(),
            $this->arrivalDefinition(),
        ];

        if ($trustedContext === []) {
            return $definitions;
        }

        return array_values(array_filter(
            $definitions,
            fn (array $definition): bool => $this->permissionGuard->allows($definition, $trustedContext),
        ));
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, 'restaurant');
        $branchId = $this->branchId($workspace, $actor);

        return match ($toolKey) {
            self::READ => $this->readReservations(
                $arguments,
                $actor,
                $workspace,
                $branchId,
            ),
            self::CONFIRM => $this->previewConfirmation(
                $arguments,
                $tenant,
                $workspace,
                $branchId,
            ),
            self::ARRIVE => $this->previewArrival(
                $arguments,
                $tenant,
                $workspace,
                $branchId,
            ),
            default => throw new AuthorizationException('The requested restaurant assistant tool is unavailable.'),
        };
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, 'restaurant');
        $workspaceId = (int) $workspace->getKey();
        $branchId = $this->branchId($workspace, $actor);
        $idempotencyKey = $this->actionIdempotencyKey($trustedContext);

        $recordId = match ($toolKey) {
            self::CONFIRM => (function () use (
                $workspaceId,
                $branchId,
                $actor,
                $arguments,
                $idempotencyKey,
            ): int {
                $reservationId = (int) $arguments['reservation_id'];

                $this->restaurant->confirmReservation(
                    $workspaceId,
                    $branchId,
                    $reservationId,
                    $actor,
                    (int) $arguments['expected_revision'],
                    (int) $arguments['table_id'],
                    $idempotencyKey,
                );

                return $reservationId;
            })(),
            self::ARRIVE => (function () use (
                $workspaceId,
                $branchId,
                $actor,
                $arguments,
                $idempotencyKey,
            ): int {
                $reservationId = (int) $arguments['reservation_id'];

                $this->restaurant->transitionReservation(
                    $workspaceId,
                    $branchId,
                    $reservationId,
                    $actor,
                    (int) $arguments['expected_revision'],
                    'arrived',
                    null,
                    $idempotencyKey,
                );

                return $reservationId;
            })(),
            default => throw new AuthorizationException('Only approved restaurant reservation writes can execute.'),
        };

        return [
            'record_id' => $recordId,
            'name' => 'رزرو رستوران شماره '.$recordId,
            'kind' => 'reservation',
            'status' => $toolKey === self::CONFIRM ? 'confirmed' : 'arrived',
        ];
    }

    /** @return array<string, mixed> */
    private function readDefinition(): array
    {
        return [
            'key' => self::READ,
            'version' => '1.0.0',
            'title' => 'خواندن رزروها و میزهای رستوران',
            'description' => 'Read a bounded list of restaurant reservations and dining-table selectors for the active authorized branch. Guest names, contact details, private notes and payment data are never returned. Selector IDs and revisions are model-only references for supported follow-up actions.',
            'operation' => 'read',
            'permissions' => ['restaurant.view'],
            'scope' => 'workspace',
            'sensitivity' => 'restaurant_operational',
            'requires_approval' => false,
            'timeout_ms' => 12_000,
            'rate_limit_per_minute' => 10,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                ],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'workspace_name',
                    'branch_name',
                    'loaded_reservations',
                    'returned_reservations',
                    'source_may_be_truncated',
                    'reservations',
                    'tables',
                    'privacy',
                ],
                'properties' => [
                    'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                    'branch_name' => ['type' => 'string', 'maxLength' => 180],
                    'loaded_reservations' => ['type' => 'integer', 'minimum' => 0],
                    'returned_reservations' => ['type' => 'integer', 'minimum' => 0],
                    'source_may_be_truncated' => ['type' => 'boolean'],
                    'reservations' => [
                        'type' => 'array',
                        'maxItems' => 50,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'selector_id',
                                'revision',
                                'area',
                                'table_number',
                                'party_size',
                                'starts_at',
                                'ends_at',
                                'status',
                                'source',
                            ],
                            'properties' => [
                                'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                'revision' => ['type' => 'integer', 'minimum' => 1],
                                'area' => ['type' => 'string', 'maxLength' => 120],
                                'table_number' => ['type' => 'string', 'maxLength' => 40],
                                'party_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                                'starts_at' => ['type' => 'string', 'maxLength' => 40],
                                'ends_at' => ['type' => 'string', 'maxLength' => 40],
                                'status' => ['type' => 'string', 'maxLength' => 24],
                                'source' => ['type' => 'string', 'maxLength' => 24],
                            ],
                        ],
                    ],
                    'tables' => [
                        'type' => 'array',
                        'maxItems' => 100,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'selector_id',
                                'area_id',
                                'table_number',
                                'capacity',
                                'status',
                                'revision',
                            ],
                            'properties' => [
                                'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                'area_id' => ['type' => 'integer', 'minimum' => 1],
                                'table_number' => ['type' => 'string', 'maxLength' => 40],
                                'capacity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                                'status' => ['type' => 'string', 'maxLength' => 24],
                                'revision' => ['type' => 'integer', 'minimum' => 1],
                            ],
                        ],
                    ],
                    'privacy' => ['type' => 'string', 'maxLength' => 240],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function confirmDefinition(): array
    {
        return [
            'key' => self::CONFIRM,
            'version' => '1.0.0',
            'title' => 'تأیید رزرو و تخصیص میز',
            'description' => 'Confirm a pending reservation by assigning an available table from the active authorized branch. Requires a reservation selector/revision from restaurant.reservations.read and a table selector from the same read. Preview and explicit approval are mandatory; capacity, area, schedule conflicts and active orders are rechecked during execution.',
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['restaurant.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'business_write',
            'requires_approval' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 5,
            'idempotency' => 'required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['reservation_id', 'expected_revision', 'table_id'],
                'properties' => [
                    'reservation_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'table_id' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'preview_schema' => $this->previewSchema(),
            'output_schema' => $this->writeOutputSchema(),
        ];
    }

    /** @return array<string, mixed> */
    private function arrivalDefinition(): array
    {
        return [
            'key' => self::ARRIVE,
            'version' => '1.0.0',
            'title' => 'ثبت حضور رزرو رستوران',
            'description' => 'Record arrival for a confirmed restaurant reservation only while it is inside its scheduled time window. Requires a reservation selector/revision from restaurant.reservations.read, non-mutating preview and explicit approval. Cancellation, no-show and billing are not available through this tool.',
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['restaurant.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'business_write',
            'requires_approval' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 5,
            'idempotency' => 'required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['reservation_id', 'expected_revision'],
                'properties' => [
                    'reservation_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'preview_schema' => $this->previewSchema(),
            'output_schema' => $this->writeOutputSchema(),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function readReservations(
        array $arguments,
        User $actor,
        Workspace $workspace,
        int $branchId,
    ): array {
        $limit = $arguments['limit'] ?? 20;

        if (! is_int($limit) || $limit < 1 || $limit > 50) {
            throw ValidationException::withMessages([
                'limit' => 'حد تعداد رزروهای خوانده‌شده باید بین ۱ تا ۵۰ باشد.',
            ]);
        }

        $data = $this->restaurant->reservationsData(
            (int) $workspace->getKey(),
            $branchId,
            $actor,
        );
        $source = collect($data['reservations'] ?? []);
        $reservations = $source
            ->take($limit)
            ->map(fn (mixed $reservation): array => [
                'selector_id' => (int) data_get($reservation, 'id', 0),
                'revision' => (int) data_get($reservation, 'revision', 0),
                'area' => $this->safeLabel(data_get($reservation, 'area_name'), 120),
                'table_number' => $this->safeLabel(data_get($reservation, 'table_number'), 40),
                'party_size' => (int) data_get($reservation, 'party_size', 0),
                'starts_at' => $this->safeLabel(data_get($reservation, 'starts_at'), 40),
                'ends_at' => $this->safeLabel(data_get($reservation, 'ends_at'), 40),
                'status' => $this->safeLabel(data_get($reservation, 'status'), 24),
                'source' => $this->safeLabel(data_get($reservation, 'source'), 24),
            ])
            ->values()
            ->all();
        $tables = collect($data['tables'] ?? [])
            ->take(100)
            ->map(fn (mixed $table): array => [
                'selector_id' => (int) data_get($table, 'id', 0),
                'area_id' => (int) data_get($table, 'area_id', 0),
                'table_number' => $this->safeLabel(data_get($table, 'table_number'), 40),
                'capacity' => (int) data_get($table, 'capacity', 0),
                'status' => $this->safeLabel(data_get($table, 'status'), 24),
                'revision' => (int) data_get($table, 'revision', 0),
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => $this->safeLabel(data_get($data, 'workspace.name'), 180),
            'branch_name' => $this->safeLabel(data_get($data, 'branch.name'), 180),
            'loaded_reservations' => $source->count(),
            'returned_reservations' => count($reservations),
            'source_may_be_truncated' => $source->count() >= 200,
            'reservations' => $reservations,
            'tables' => $tables,
            'privacy' => 'نام و اطلاعات تماس مهمان، یادداشت خصوصی و اطلاعات مالی در اختیار دستیار قرار نمی‌گیرد.',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function previewConfirmation(
        array $arguments,
        Tenant $tenant,
        Workspace $workspace,
        int $branchId,
    ): array {
        $reservation = $this->reservationRow(
            $tenant,
            $workspace,
            $branchId,
            (int) $arguments['reservation_id'],
        );

        if ($reservation->status !== 'pending') {
            throw ValidationException::withMessages([
                'reservation_id' => 'فقط رزرو در انتظار قابل تأیید است.',
            ]);
        }

        if ((int) $reservation->revision !== (int) $arguments['expected_revision']) {
            throw ValidationException::withMessages([
                'expected_revision' => 'نسخه رزرو تغییر کرده است؛ فهرست را تازه‌سازی کنید.',
            ]);
        }

        $tableId = (int) $arguments['table_id'];
        $table = DB::table('restaurant_dining_tables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', $tableId)
            ->first();

        if (! $table
            || $table->status !== 'available'
            || (int) $table->capacity < (int) $reservation->party_size
            || ($reservation->area_id !== null && (int) $table->area_id !== (int) $reservation->area_id)) {
            throw ValidationException::withMessages([
                'table_id' => 'میز آزاد با ظرفیت و سالن سازگار با رزرو انتخاب نشده است.',
            ]);
        }

        $overlap = DB::table('restaurant_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('table_id', $tableId)
            ->whereIn('status', ['confirmed', 'arrived', 'seated'])
            ->where('starts_at', '<', $reservation->ends_at)
            ->where('ends_at', '>', $reservation->starts_at)
            ->exists();

        $activeOrder = DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('table_id', $tableId)
            ->whereIn('status', ['submitted', 'confirmed', 'preparing', 'ready'])
            ->exists();

        if ($overlap || $activeOrder) {
            throw ValidationException::withMessages([
                'table_id' => 'میز در بازه رزرو با رزرو یا سفارش فعال دیگری تداخل دارد.',
            ]);
        }

        $subject = 'رزرو شماره '.(int) $reservation->id.' · میز '.$this->safeLabel($table->table_number, 40);

        return $this->previewPayload(
            self::CONFIRM,
            $tenant,
            $workspace,
            $branchId,
            $subject,
            'پس از تأیید، رزرو به میز انتخاب‌شده اختصاص می‌یابد و وضعیت میز رزرو می‌شود.',
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function previewArrival(
        array $arguments,
        Tenant $tenant,
        Workspace $workspace,
        int $branchId,
    ): array {
        $reservation = $this->reservationRow(
            $tenant,
            $workspace,
            $branchId,
            (int) $arguments['reservation_id'],
        );

        if ($reservation->status !== 'confirmed'
            || (int) $reservation->revision !== (int) $arguments['expected_revision']) {
            throw ValidationException::withMessages([
                'reservation_id' => 'فقط رزرو تأییدشده با نسخه فعلی قابل ثبت حضور است.',
            ]);
        }

        $startsAt = CarbonImmutable::parse((string) $reservation->starts_at, 'UTC');
        $endsAt = CarbonImmutable::parse((string) $reservation->ends_at, 'UTC');
        $nowUtc = now()->utc();

        if ($startsAt->greaterThan($nowUtc) || $endsAt->lessThanOrEqualTo($nowUtc)) {
            throw ValidationException::withMessages([
                'reservation_id' => 'ثبت حضور فقط در بازه زمانی رزرو مجاز است.',
            ]);
        }

        return $this->previewPayload(
            self::ARRIVE,
            $tenant,
            $workspace,
            $branchId,
            'رزرو شماره '.(int) $reservation->id,
            'پس از تأیید، حضور مهمان برای این رزرو ثبت می‌شود.',
        );
    }

    private function reservationRow(
        Tenant $tenant,
        Workspace $workspace,
        int $branchId,
        int $reservationId,
    ): object {
        $reservation = DB::table('restaurant_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', $reservationId)
            ->first();

        if (! $reservation) {
            throw ValidationException::withMessages([
                'reservation_id' => 'رزرو در شعبه فعال پیدا نشد.',
            ]);
        }

        return $reservation;
    }

    /**
     * @return array<string, mixed>
     */
    private function previewPayload(
        string $operation,
        Tenant $tenant,
        Workspace $workspace,
        int $branchId,
        string $subject,
        string $effect,
    ): array {
        $branchName = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branchId)
            ->value('name');

        return [
            'operation' => $operation,
            'workspace_name' => $this->safeLabel($workspace->name, 180),
            'branch_name' => $this->safeLabel($branchName, 180),
            'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
            'summary' => mb_substr($effect.' '.$subject, 0, 400, 'UTF-8'),
        ];
    }

    /** @return array<string, mixed> */
    private function previewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'branch_name', 'subject_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 80],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'branch_name' => ['type' => 'string', 'maxLength' => 180],
                'subject_name' => ['type' => 'string', 'maxLength' => 180],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function writeOutputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'kind', 'status'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 180],
                'kind' => ['type' => 'string', 'enum' => ['reservation']],
                'status' => ['type' => 'string', 'enum' => ['confirmed', 'arrived']],
            ],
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

        if (! $actor instanceof User || ! $tenant instanceof Tenant || ! $workspace instanceof Workspace) {
            return null;
        }

        $tenantId = (int) $tenant->getKey();
        $workspaceId = (int) $workspace->getKey();

        if ($tenantId < 1
            || $workspaceId < 1
            || (int) $workspace->tenant_id !== $tenantId
            || $this->tenantContext->id() !== $tenantId
            || $this->workspaceContext->id() !== $workspaceId) {
            return null;
        }

        return [$actor, $tenant, $workspace];
    }

    /**
     * @param  array<string, mixed>  $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active Tenant and Workspace are required.');
    }

    private function branchId(Workspace $workspace, User $actor): int
    {
        $branchId = $this->restaurant->workspaceEntryBranchId(
            (int) $workspace->getKey(),
            $actor,
        );

        if ($branchId === null) {
            throw new AuthorizationException('An accessible active restaurant branch is required.');
        }

        return $branchId;
    }

    /** @param array<string, mixed> $trustedContext */
    private function actionIdempotencyKey(array $trustedContext): string
    {
        $publicId = $trustedContext['action_public_id'] ?? null;

        if (! is_string($publicId) || preg_match('/^[0-9a-f-]{36}$/i', $publicId) !== 1) {
            throw new AuthorizationException('A trusted action identity is required for restaurant execution.');
        }

        return 'ai-action:'.$publicId;
    }

    private function safeLabel(mixed $value, int $maximumLength = 180): string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return '';
        }

        return mb_substr(trim((string) $value), 0, $maximumLength, 'UTF-8');
    }
}
