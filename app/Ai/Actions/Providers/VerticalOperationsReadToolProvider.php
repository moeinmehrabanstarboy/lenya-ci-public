<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Contracts\AiToolProvider;
use App\Models\Branch;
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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class VerticalOperationsReadToolProvider implements AiToolProvider
{
    private const BRANCH_ARGUMENTS = [
        'branch_name',
        'branch_city',
        'branch_province',
    ];

    /** @var array<string, array{module: string, label: string, permission: string, service: string, sample_limit: int}> */
    private const MODULES = [
        'hospitality.overview.read' => [
            'module' => 'hospitality',
            'label' => 'هتل و اقامتگاه',
            'permission' => 'hospitality.view',
            'service' => 'hospitality',
            'sample_limit' => 200,
        ],
        'restaurant.overview.read' => [
            'module' => 'restaurant',
            'label' => 'رستوران و کافه',
            'permission' => 'restaurant.view',
            'service' => 'restaurant',
            'sample_limit' => 100,
        ],
        'gaming.overview.read' => [
            'module' => 'gaming',
            'label' => 'مرکز بازی',
            'permission' => 'gaming.view',
            'service' => 'gaming',
            'sample_limit' => 100,
        ],
    ];

    public function __construct(
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly HospitalityService $hospitality,
        private readonly RestaurantService $restaurant,
        private readonly GamingCenterService $gaming,
    ) {}

    /**
     * @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        $scope = $this->workspaceScope($trustedContext);

        if ($scope === null) {
            return [];
        }

        [$actor, $tenant, $workspace] = $scope;
        $definitions = [];

        foreach (self::MODULES as $toolKey => $module) {
            try {
                $this->profileAccess->assertSupportsModule($workspace, $module['module']);

                if ($this->defaultBranchId($module['service'], (int) $workspace->getKey(), $actor) === null) {
                    continue;
                }
            } catch (AuthorizationException|ModelNotFoundException|HttpExceptionInterface) {
                continue;
            }

            $definitions[] = [
                'key' => $toolKey,
                'description' => sprintf(
                    'Read a bounded, privacy-safe operational summary for the authorized %s module in the active workspace. This is read-only. Never infer missing records, expose guest/player personal details, or claim that this tool changed anything. An optional exact branch name can narrow the summary; the server verifies branch access again.',
                    $module['label'],
                ),
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'branch_name' => [
                            'type' => 'string',
                            'minLength' => 1,
                            'maxLength' => 150,
                            'description' => 'Exact active branch name. Omit to use the first branch accessible to the current user.',
                        ],
                        'branch_city' => [
                            'type' => 'string',
                            'maxLength' => 100,
                            'description' => 'Required only when the exact branch name is not unique.',
                        ],
                        'branch_province' => [
                            'type' => 'string',
                            'maxLength' => 100,
                            'description' => 'Optional disambiguation for a repeated branch name.',
                        ],
                    ],
                ],
            ];
        }

        return $definitions;
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        $module = self::MODULES[$toolKey] ?? null;

        if ($module === null) {
            throw new AuthorizationException('The requested application read tool is unavailable.');
        }

        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, self::BRANCH_ARGUMENTS, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط فیلترهای شعبه مجاز هستند.',
                ]);
            }
        }

        $branchName = $arguments['branch_name'] ?? null;
        $branchCity = $arguments['branch_city'] ?? null;
        $branchProvince = $arguments['branch_province'] ?? null;

        foreach ([
            'branch_name' => [$branchName, 150],
            'branch_city' => [$branchCity, 100],
            'branch_province' => [$branchProvince, 100],
        ] as $field => [$value, $maximum]) {
            if ($value !== null && (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum)) {
                throw ValidationException::withMessages([
                    $field => 'مقدار فیلتر شعبه معتبر نیست.',
                ]);
            }
        }

        if (($branchCity !== null || $branchProvince !== null) && $branchName === null) {
            throw ValidationException::withMessages([
                'branch_name' => 'برای استفاده از شهر یا استان، نام دقیق شعبه را نیز وارد کنید.',
            ]);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, $module['module']);

        $branchId = $this->resolveBranchId(
            $module['service'],
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            $branchName,
            $branchCity,
            $branchProvince,
        );

        $data = match ($module['service']) {
            'hospitality' => $this->hospitality->pageData((int) $workspace->getKey(), $branchId, $actor),
            'restaurant' => $this->restaurant->pageData((int) $workspace->getKey(), $branchId, $actor),
            'gaming' => $this->gaming->pageData((int) $workspace->getKey(), $branchId, $actor),
            default => throw new AuthorizationException('The requested application module is unavailable.'),
        };

        return match ($module['service']) {
            'hospitality' => $this->hospitalitySummary($data),
            'restaurant' => $this->restaurantSummary($data),
            'gaming' => $this->gamingSummary($data),
            default => throw new AuthorizationException('The requested application module is unavailable.'),
        };
    }

    /**
     * @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace') {
            return null;
        }

        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User || ! $tenant instanceof Tenant || ! $workspace instanceof Workspace) {
            return null;
        }

        $tenantId = (int) $tenant->getKey();
        $workspaceId = (int) $workspace->getKey();

        if (
            $tenantId < 1
            || $workspaceId < 1
            || (int) $workspace->tenant_id !== $tenantId
            || $this->tenantContext->id() !== $tenantId
            || $this->workspaceContext->id() !== $workspaceId
            || (isset($trustedContext['tenant_id']) && (int) $trustedContext['tenant_id'] !== $tenantId)
            || (isset($trustedContext['workspace_id']) && (int) $trustedContext['workspace_id'] !== $workspaceId)
        ) {
            return null;
        }

        return [$actor, $tenant, $workspace];
    }

    /**
     * @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active workspace conversation is required.');
    }

    private function defaultBranchId(string $service, int $workspaceId, User $actor): ?int
    {
        $branchId = match ($service) {
            'hospitality' => $this->hospitality->workspaceEntryBranchId($workspaceId, $actor),
            'restaurant' => $this->restaurant->workspaceEntryBranchId($workspaceId, $actor),
            'gaming' => $this->gaming->workspaceEntryBranchId($workspaceId, $actor),
            default => null,
        };

        return $branchId === null ? null : (int) $branchId;
    }

    private function resolveBranchId(
        string $service,
        int $tenantId,
        int $workspaceId,
        User $actor,
        mixed $branchName,
        mixed $branchCity,
        mixed $branchProvince,
    ): int {
        if ($branchName === null) {
            $branchId = $this->defaultBranchId($service, $workspaceId, $actor);

            if ($branchId === null) {
                throw ValidationException::withMessages([
                    'branch_name' => 'در این فضای کاری شعبه فعالی در محدوده دسترسی شما وجود ندارد.',
                ]);
            }

            return $branchId;
        }

        $query = Branch::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('status', 'active')
            ->where('name', trim($branchName));

        if (is_string($branchCity)) {
            $query->where('city', trim($branchCity));
        }

        if (is_string($branchProvince)) {
            $query->where('province', trim($branchProvince));
        }

        $matches = $query->limit(2)->get(['id']);

        if ($matches->count() !== 1) {
            throw ValidationException::withMessages([
                'branch_name' => $matches->isEmpty()
                    ? 'شعبه فعال با این مشخصات در فضای کاری جاری پیدا نشد.'
                    : 'نام شعبه تکراری است؛ شهر یا استان دقیق آن را نیز مشخص کنید.',
            ]);
        }

        // Each vertical service independently rechecks branch membership,
        // workspace membership, module state, and current tenant before returning data.
        return (int) $matches->first()->getKey();
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function hospitalitySummary(array $data): array
    {
        $rooms = collect($data['rooms'] ?? []);
        $reservations = collect($data['reservations'] ?? []);
        $stays = collect($data['stays'] ?? []);
        $tasks = collect($data['tasks'] ?? []);

        return [
            'module' => 'hospitality',
            'workspace_name' => $this->safeLabel(data_get($data, 'workspace.name')),
            'branch_name' => $this->safeLabel(data_get($data, 'branch.name')),
            'rooms' => [
                'sample_count' => $rooms->count(),
                'by_operational_status' => $this->statusCounts($rooms, 'operational_status'),
            ],
            'reservations' => [
                'recent_sample_count' => $reservations->count(),
                'by_status' => $this->statusCounts($reservations, 'status'),
                'sample_limit' => 200,
            ],
            'stays' => [
                'recent_sample_count' => $stays->count(),
                'by_status' => $this->statusCounts($stays, 'status'),
                'sample_limit' => 200,
            ],
            'housekeeping_tasks' => [
                'recent_sample_count' => $tasks->count(),
                'by_status' => $this->statusCounts($tasks, 'status'),
                'sample_limit' => 200,
            ],
            'privacy' => 'Guest names, contact details, stay notes and individual financial amounts are intentionally excluded.',
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function restaurantSummary(array $data): array
    {
        $orders = collect($data['orders'] ?? []);
        $menuItems = collect($data['menuItems'] ?? []);
        $tables = collect($data['tables'] ?? []);
        $arrivedReservations = collect($data['arrivedReservations'] ?? []);
        $inventory = is_array($data['restaurantInventory'] ?? null) ? $data['restaurantInventory'] : [];
        $products = collect($inventory['products'] ?? []);

        return [
            'module' => 'restaurant',
            'workspace_name' => $this->safeLabel(data_get($data, 'workspace.name')),
            'branch_name' => $this->safeLabel(data_get($data, 'branch.name')),
            'orders' => [
                'recent_sample_count' => $orders->count(),
                'by_status' => $this->statusCounts($orders, 'status'),
                'sample_limit' => 100,
            ],
            'menu' => [
                'category_count' => collect($data['menuCategories'] ?? [])->count(),
                'item_count' => $menuItems->count(),
                'available_item_count' => $menuItems->filter(
                    static fn (mixed $item): bool => (bool) data_get($item, 'is_available', false),
                )->count(),
            ],
            'dining_tables' => [
                'count' => $tables->count(),
                'by_status' => $this->statusCounts($tables, 'status'),
            ],
            'currently_arrived_reservations_sample_count' => $arrivedReservations->count(),
            'inventory' => [
                'product_sample_count' => $products->count(),
                'sample_limit' => 100,
            ],
            'privacy' => 'Guest details, order notes, employee details and individual payment data are intentionally excluded.',
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function gamingSummary(array $data): array
    {
        $stations = collect($data['stations'] ?? []);
        $sessions = collect($data['sessions'] ?? []);

        return [
            'module' => 'gaming',
            'workspace_name' => $this->safeLabel(data_get($data, 'workspace.name')),
            'branch_name' => $this->safeLabel(data_get($data, 'branch.name')),
            'stations' => [
                'count' => $stations->count(),
                'by_status' => $this->statusCounts($stations, 'status'),
            ],
            'sessions' => [
                'recent_sample_count' => $sessions->count(),
                'by_status' => $this->statusCounts($sessions, 'status'),
                'active_count' => $sessions->filter(
                    static fn (mixed $session): bool => data_get($session, 'status') === 'active',
                )->count(),
                'sample_limit' => 100,
            ],
            'catalog' => [
                'tariff_count' => collect($data['tariffs'] ?? [])->count(),
                'time_package_count' => collect($data['timePackages'] ?? [])->count(),
                'service_count' => collect($data['catalogServices'] ?? [])->count(),
            ],
            'privacy' => 'Player details, result histories, payment records and individual financial amounts are intentionally excluded.',
        ];
    }

    /**
     * @param iterable<mixed> $records
     * @return array<string, int>
     */
    private function statusCounts(iterable $records, string $field): array
    {
        return collect($records)
            ->map(static fn (mixed $record): mixed => data_get($record, $field))
            ->filter(static fn (mixed $status): bool => is_string($status) && $status !== '')
            ->countBy()
            ->sortKeys()
            ->all();
    }

    private function safeLabel(mixed $value): string
    {
        return is_string($value) ? mb_substr($value, 0, 180, 'UTF-8') : '';
    }
}
