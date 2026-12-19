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
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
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
        'restaurant.dining_table.update' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ویرایش میز رستوران'],
        'restaurant.dining_table.transition' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'تغییر وضعیت عملیاتی میز'],
        'gaming.station.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد ایستگاه بازی'],
        'gaming.station.update' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ویرایش ایستگاه بازی'],
        'gaming.station.transition' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'تغییر وضعیت ایستگاه بازی'],
        'hospitality.rate.create' => ['module' => 'hospitality', 'permission' => 'hospitality.manage', 'service' => 'hospitality', 'title' => 'ایجاد تعرفه اقامت'],
        'restaurant.menu_category.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد دسته‌بندی منو'],
        'restaurant.menu_item.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد آیتم منو'],
        'restaurant.menu_item.update' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ویرایش آیتم منو'],
        'restaurant.menu_category.update' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ویرایش دسته‌بندی منو'],
        'restaurant.modifier_group.update' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ویرایش گروه افزودنی منو'],
        'restaurant.modifier.update' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ویرایش افزودنی منو'],
        'restaurant.modifier_group.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد گروه افزودنی منو'],
        'restaurant.modifier.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد افزودنی منو'],
        'restaurant.menu_state.transition' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'تغییر وضعیت پیکربندی منو'],
        'restaurant.menu_item.modifier_group.attach' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'اتصال گروه افزودنی به آیتم منو'],
        'restaurant.inventory.warehouse.set' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'تغییر انبار پیش‌فرض مواد اولیه شعبه'],
        'restaurant.order.kitchen.transition' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'به‌روزرسانی وضعیت آماده‌سازی سفارش'],
        'gaming.tariff.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد تعرفه بازی'],
        'gaming.tariff.update' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ویرایش تعرفه شعبه'],
        'gaming.tariff.status.set' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'فعال یا غیرفعال‌کردن تعرفه شعبه'],
        'gaming.time_package.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد بسته زمانی'],
        'gaming.catalog_service.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد خدمت جانبی'],
        'restaurant.reservation.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد رزرو رستوران'],
        'restaurant.reservation.confirm' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'تأیید رزرو و تخصیص میز'],
        'restaurant.reservation.arrive' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ثبت حضور رزرو'],
        'gaming.reservation.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد رزرو مرکز بازی'],
        'gaming.reservation.confirm' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'تأیید رزرو و تخصیص ایستگاه'],
        'gaming.reservation.arrive' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ثبت حضور رزرو'],
        'restaurant.waitlist.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'افزودن مهمان به صف انتظار رستوران'],
        'gaming.waitlist.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'افزودن بازیکن به صف انتظار'],
        'hospitality.housekeeping.task.transition' => ['module' => 'hospitality', 'permission' => 'hospitality.manage', 'service' => 'hospitality', 'title' => 'تغییر وضعیت وظیفه خانه‌داری'],
        'hospitality.housekeeping.task.assign' => ['module' => 'hospitality', 'permission' => 'hospitality.manage', 'service' => 'hospitality', 'title' => 'تخصیص مسئول وظیفه خانه‌داری'],
        'restaurant.waitlist.transition' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'تغییر وضعیت صف انتظار رستوران'],
        'gaming.waitlist.transition' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'تغییر وضعیت صف انتظار مرکز بازی'],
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
        $scope = $trustedContext === [] ? null : $this->workspaceScope($trustedContext);
        if ($trustedContext !== [] && $scope === null) {
            return [];
        }

        $definitions = [];
        foreach (self::TOOLS as $key => $tool) {
            if ($trustedContext !== []) {
                [$actor, , $workspace] = $scope;
                try {
                    $this->profileAccess->assertSupportsModule($workspace, $tool['module']);
                    if ($this->branchId($tool['service'], (int) $workspace->getKey(), $actor) === null) {
                        continue;
                    }
                } catch (AuthorizationException|ModelNotFoundException|HttpExceptionInterface) {
                    continue;
                }
            }

            $definitions[] = [
                'key' => $key,
                'version' => '1.0.0',
                'title' => $tool['title'],
                'description' => (str_ends_with($key, '.transition')
                    || str_ends_with($key, '.update')
                    || str_ends_with($key, '.status.set')
                    || str_ends_with($key, '.confirm')
                    || str_ends_with($key, '.arrive')
                    || str_ends_with($key, '.assign')
                    || str_ends_with($key, '.attach')
                    ? 'Update an existing scoped operational record through the existing '
                    : 'Create a scoped operational record through the existing ').$tool['module'].' domain service. Requires explicit preview and approval; branch and workspace authorization are rechecked at execution.',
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
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        $tool = self::TOOLS[$toolKey] ?? null;
        if ($tool === null) {
            throw new AuthorizationException('The requested vertical action is unavailable.');
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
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
            'restaurant.dining_table.update' => $this->diningTablePreviewSubject($tenant, $workspace, $branchId, $arguments, true),
            'restaurant.dining_table.transition' => $this->diningTablePreviewSubject($tenant, $workspace, $branchId, $arguments, false),
            'gaming.station.create' => (string) $arguments['name'],
            'gaming.station.update' => $this->gamingStationPreviewSubject($tenant, $workspace, $branchId, $arguments, true),
            'gaming.station.transition' => $this->gamingStationPreviewSubject($tenant, $workspace, $branchId, $arguments, false),
            'hospitality.rate.create' => (string) $arguments['name'],
            'restaurant.menu_category.create' => (string) $arguments['name'],
            'restaurant.menu_item.create' => (string) $arguments['name'],
            'restaurant.menu_item.update' => (string) $arguments['name'],
            'restaurant.menu_category.update', 'restaurant.modifier_group.update', 'restaurant.modifier.update' => $this->menuEntityUpdatePreviewDetails($tenant, $workspace, $toolKey, $arguments)['subject_name'],
            'restaurant.modifier_group.create', 'restaurant.modifier.create' => (string) $arguments['name'],
            'restaurant.menu_state.transition' => $this->menuConfigurationPreviewSubject($tenant, $workspace, $arguments),
            'restaurant.menu_item.modifier_group.attach' => $this->menuItemModifierAttachmentPreviewSubject($tenant, $workspace, $arguments),
            'restaurant.inventory.warehouse.set' => $this->restaurantInventoryWarehousePreviewDetails($tenant, $workspace, $branchId, $arguments)['subject_name'],
            'restaurant.order.kitchen.transition' => $this->restaurantOrderKitchenPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.tariff.create' => (string) $arguments['name'],
            'gaming.reservation.confirm' => $this->gamingReservationConfirmPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.reservation.arrive' => $this->gamingReservationArrivePreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.waitlist.transition' => $this->gamingWaitlistTransitionPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.tariff.update' => $this->gamingTariffPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.tariff.status.set' => $this->gamingTariffPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.time_package.create' => (string) $arguments['name'],
            'gaming.catalog_service.create' => (string) $arguments['name'],
            'restaurant.reservation.create' => 'رزرو برای '.(int) $arguments['party_size'].' نفر در '.(string) $arguments['starts_at'],
            'restaurant.reservation.confirm' => $this->restaurantReservationConfirmPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'restaurant.reservation.arrive' => $this->restaurantReservationArrivePreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.reservation.create' => 'رزرو '.(string) $arguments['device_type'].' برای '.(int) $arguments['party_size'].' نفر در '.(string) $arguments['starts_at'],
            'restaurant.waitlist.create' => 'صف انتظار برای '.(int) $arguments['party_size'].' نفر',
            'gaming.waitlist.create' => 'صف انتظار '.(string) $arguments['device_type'].' برای '.(int) $arguments['party_size'].' نفر',
            'hospitality.housekeeping.task.transition' => 'وظیفه خانه‌داری شماره '.(int) $arguments['task_id'],
            'hospitality.housekeeping.task.assign' => $this->housekeepingTaskAssignmentPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'restaurant.waitlist.transition' => 'نوبت صف انتظار رستوران شماره '.(int) $arguments['entry_id'],
            'gaming.waitlist.transition' => 'نوبت صف انتظار مرکز بازی شماره '.(int) $arguments['entry_id'],
            default => '',
        };
        $subject = trim($subject);
        if ($subject === '') {
            throw ValidationException::withMessages(['name' => 'عنوان رکورد الزامی است.']);
        }

        $updateDetails = in_array($toolKey, [
            'restaurant.menu_category.update',
            'restaurant.modifier_group.update',
            'restaurant.modifier.update',
        ], true)
            ? $this->menuEntityUpdatePreviewDetails($tenant, $workspace, $toolKey, $arguments)
            : null;

        $inventoryWarehouseDetails = $toolKey === 'restaurant.inventory.warehouse.set'
            ? $this->restaurantInventoryWarehousePreviewDetails($tenant, $workspace, $branchId, $arguments)
            : null;

        return [
            'operation' => $toolKey,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
            'summary' => mb_substr(
                $inventoryWarehouseDetails['summary'] ?? ($updateDetails['summary'] ?? ($tool['title'].' «'.$subject.'» در شعبه شماره '.$branchId)),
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
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        $tool = self::TOOLS[$toolKey] ?? null;
        if ($tool === null) {
            throw new AuthorizationException('The requested vertical action is unavailable.');
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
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
            'restaurant.dining_table.update' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->updateDiningTable(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['table_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    [
                        'area_id' => (int) $arguments['area_id'],
                        'table_number' => (string) $arguments['table_number'],
                        'capacity' => (int) $arguments['capacity'],
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['table_id'];
            })(),
            'restaurant.dining_table.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->transitionDiningTableStatus(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['table_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    (string) $arguments['next_status'],
                    $key,
                    (string) $arguments['reason'],
                );

                return (int) $arguments['table_id'];
            })(),
            'gaming.station.create' => $this->gaming->createStation($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'gaming.station.update' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->updateStation(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['station_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    [
                        'name' => (string) $arguments['name'],
                        'device_type' => (string) $arguments['device_type'],
                        'capacity' => (int) $arguments['capacity'],
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['station_id'];
            })(),
            'gaming.station.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->transitionStationStatus(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['station_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    (string) $arguments['next_status'],
                    (string) $arguments['reason'],
                    $key,
                );

                return (int) $arguments['station_id'];
            })(),
            'hospitality.rate.create' => $this->hospitality->createRate($workspaceId, $branchId, $actor, $arguments),
            'restaurant.menu_category.create' => $this->restaurant->createMenuCategory($workspaceId, $branchId, $actor, (string) $arguments['name'], (int) ($arguments['sort_order'] ?? 0)),
            'restaurant.menu_item.create' => $this->restaurant->createMenuItem($workspaceId, $branchId, $actor, $arguments),
            'restaurant.modifier_group.create' => $this->restaurant->createModifierGroup($workspaceId, $branchId, $actor, (string) $arguments['name'], (int) ($arguments['min_selections'] ?? 0), (int) $arguments['max_selections']),
            'restaurant.modifier.create' => $this->restaurant->createModifier($workspaceId, $branchId, $actor, (int) $arguments['group_id'], (string) $arguments['name'], (string) $arguments['price_delta']),
            'restaurant.order.kitchen.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->transitionOrder($workspaceId, $branchId, (int) $arguments['order_id'], $actor, [...$arguments, 'idempotency_key' => $key]);

                return (int) $arguments['order_id'];
            })(),
            'restaurant.menu_item.modifier_group.attach' => (function () use ($workspaceId, $branchId, $actor, $arguments): int {
                $this->restaurant->attachModifierGroup($workspaceId, $branchId, $actor, (int) $arguments['item_id'], (int) $arguments['group_id']);

                return (int) $arguments['item_id'];
            })(),
            'restaurant.inventory.warehouse.set' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->setInventoryWarehouse(
                    $workspaceId,
                    $branchId,
                    $actor,
                    (int) $arguments['warehouse_id'],
                    (int) $arguments['expected_revision'],
                    $key,
                );

                return $branchId;
            })(),
            'restaurant.menu_state.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->transitionMenuState($workspaceId, $branchId, $actor, (string) $arguments['subject_type'], (int) $arguments['subject_id'], (int) $arguments['expected_revision'], (string) $arguments['next_status'], $key);

                return (int) $arguments['subject_id'];
            })(),
            'restaurant.menu_item.update' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->updateMenuEntity(
                    $workspaceId,
                    $branchId,
                    $actor,
                    'menu_item',
                    (int) $arguments['item_id'],
                    (int) $arguments['expected_revision'],
                    [
                        'category_id' => (int) $arguments['category_id'],
                        'name' => (string) $arguments['name'],
                        'description' => (string) ($arguments['description'] ?? ''),
                        'price' => (string) $arguments['price'],
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['item_id'];
            })(),
            'restaurant.menu_category.update' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->updateMenuEntity(
                    $workspaceId,
                    $branchId,
                    $actor,
                    'menu_category',
                    (int) $arguments['category_id'],
                    (int) $arguments['expected_revision'],
                    [
                        'name' => (string) $arguments['name'],
                        'sort_order' => (int) $arguments['sort_order'],
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['category_id'];
            })(),
            'restaurant.modifier_group.update' => (function () use ($workspaceId, $branchId, $actor, $tenant, $workspace, $arguments, $key): int {
                $group = DB::table('restaurant_modifier_groups')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', (int) $arguments['group_id'])
                    ->first();
                if (! $group) {
                    throw ValidationException::withMessages(['group_id' => 'گروه افزودنی در این فضای کاری وجود ندارد.']);
                }

                $this->restaurant->updateMenuEntity(
                    $workspaceId,
                    $branchId,
                    $actor,
                    'modifier_group',
                    (int) $arguments['group_id'],
                    (int) $arguments['expected_revision'],
                    [
                        'name' => (string) $arguments['name'],
                        'min_selections' => (int) $group->min_selections,
                        'max_selections' => (int) $group->max_selections,
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['group_id'];
            })(),
            'restaurant.modifier.update' => (function () use ($workspaceId, $branchId, $actor, $tenant, $workspace, $arguments, $key): int {
                $modifier = DB::table('restaurant_modifiers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', (int) $arguments['modifier_id'])
                    ->first();
                if (! $modifier) {
                    throw ValidationException::withMessages(['modifier_id' => 'افزودنی در این فضای کاری وجود ندارد.']);
                }

                $this->restaurant->updateMenuEntity(
                    $workspaceId,
                    $branchId,
                    $actor,
                    'modifier',
                    (int) $arguments['modifier_id'],
                    (int) $arguments['expected_revision'],
                    [
                        'group_id' => (int) $modifier->group_id,
                        'name' => (string) $arguments['name'],
                        'price_delta' => (string) $arguments['price_delta'],
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['modifier_id'];
            })(),
            'gaming.tariff.create' => $this->gaming->createTariff($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'gaming.tariff.update' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->updateTariff($workspaceId, $branchId, (int) $arguments['tariff_id'], $actor, (int) $arguments['expected_revision'], [...$arguments, 'idempotency_key' => $key]);

                return (int) $arguments['tariff_id'];
            })(),
            'gaming.tariff.status.set' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->setTariffStatus($workspaceId, $branchId, (int) $arguments['tariff_id'], $actor, (int) $arguments['expected_revision'], (string) $arguments['next_status'] === 'active', $key);

                return (int) $arguments['tariff_id'];
            })(),
            'gaming.time_package.create' => $this->gaming->createTimePackage($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'gaming.catalog_service.create' => $this->gaming->createCatalogService($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'restaurant.reservation.create' => $this->restaurant->createReservation($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'restaurant.reservation.confirm' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->confirmReservation(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['reservation_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    (int) $arguments['table_id'],
                    $key,
                );

                return (int) $arguments['reservation_id'];
            })(),
            'restaurant.reservation.arrive' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->transitionReservation(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['reservation_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    'arrived',
                    null,
                    $key,
                );

                return (int) $arguments['reservation_id'];
            })(),
            'gaming.reservation.create' => $this->gaming->createReservation($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'gaming.waitlist.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->transitionWaitlistEntry($workspaceId, $branchId, (int) $arguments['entry_id'], $actor, (int) $arguments['expected_revision'], (string) $arguments['next_status'], isset($arguments['station_id']) ? (int) $arguments['station_id'] : null, null, $key);

                return (int) $arguments['entry_id'];
            })(),
            'gaming.reservation.arrive' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->transitionReservation($workspaceId, $branchId, (int) $arguments['reservation_id'], $actor, (int) $arguments['expected_revision'], 'arrived', null, $key);

                return (int) $arguments['reservation_id'];
            })(),
            'gaming.reservation.confirm' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->confirmReservation($workspaceId, $branchId, (int) $arguments['reservation_id'], $actor, (int) $arguments['expected_revision'], (int) $arguments['station_id'], $key);

                return (int) $arguments['reservation_id'];
            })(),
            'restaurant.waitlist.create' => $this->restaurant->createWaitlistEntry($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'gaming.waitlist.create' => $this->gaming->createWaitlistEntry($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'hospitality.housekeeping.task.assign' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key, $tenant, $workspace): int {
                $assigneeId = $this->resolveHousekeepingAssigneeId($tenant, $workspace, $branchId, (string) $arguments['assignee_name']);
                $this->hospitality->assignHousekeepingTask($workspaceId, $branchId, (int) $arguments['task_id'], $actor, (int) $arguments['expected_revision'], $assigneeId, $key);

                return (int) $arguments['task_id'];
            })(),
            'hospitality.housekeeping.task.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->hospitality->transitionHousekeepingTask($workspaceId, $branchId, (int) $arguments['task_id'], $actor, (int) $arguments['expected_revision'], (string) $arguments['next_status'], (string) $arguments['reason'], $key);

                return (int) $arguments['task_id'];
            })(),
            'restaurant.waitlist.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->transitionWaitlistEntry($workspaceId, $branchId, (int) $arguments['entry_id'], $actor, (int) $arguments['expected_revision'], (string) $arguments['next_status'], (string) $arguments['reason'], $key);

                return (int) $arguments['entry_id'];
            })(),
            'gaming.waitlist.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->transitionWaitlistEntry($workspaceId, $branchId, (int) $arguments['entry_id'], $actor, (int) $arguments['expected_revision'], (string) $arguments['next_status'], null, (string) $arguments['reason'], $key);

                return (int) $arguments['entry_id'];
            })(),
            default => throw new AuthorizationException('The requested vertical action is unavailable.'),
        };

        $name = match ($toolKey) {
            'hospitality.room_type.create', 'restaurant.dining_area.create', 'gaming.station.create' => (string) $arguments['name'],
            'hospitality.room.create' => (string) $arguments['room_number'],
            'hospitality.housekeeping.task.create' => (string) $arguments['title'],
            'restaurant.dining_table.create', 'restaurant.dining_table.update' => (string) $arguments['table_number'],
            'gaming.station.update' => (string) $arguments['name'],
            'gaming.station.transition' => 'ایستگاه شماره '.(int) $recordId,
            'restaurant.dining_table.transition' => 'میز شماره '.(int) $recordId,
            'hospitality.rate.create' => (string) $arguments['name'],
            'restaurant.menu_category.create' => (string) $arguments['name'],
            'restaurant.menu_item.create' => (string) $arguments['name'],
            'restaurant.menu_item.update' => (string) $arguments['name'],
            'restaurant.modifier_group.create', 'restaurant.modifier.create' => (string) $arguments['name'],
            'restaurant.menu_state.transition' => match ($arguments['subject_type']) {
                'menu_category' => 'دسته منو', 'menu_item' => 'آیتم منو', 'modifier_group' => 'گروه افزودنی', default => 'افزودنی منو'
            },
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
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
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
        'restaurant.dining_table.update' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ویرایش میز رستوران'],
        'restaurant.dining_table.transition' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'تغییر وضعیت عملیاتی میز'],
        'gaming.station.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد ایستگاه بازی'],
        'gaming.station.update' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ویرایش ایستگاه بازی'],
        'gaming.station.transition' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'تغییر وضعیت ایستگاه بازی'],
        'hospitality.rate.create' => ['module' => 'hospitality', 'permission' => 'hospitality.manage', 'service' => 'hospitality', 'title' => 'ایجاد تعرفه اقامت'],
        'restaurant.menu_category.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد دسته‌بندی منو'],
        'restaurant.menu_item.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد آیتم منو'],
        'restaurant.menu_item.update' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ویرایش آیتم منو'],
        'restaurant.menu_category.update' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ویرایش دسته‌بندی منو'],
        'restaurant.modifier_group.update' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ویرایش گروه افزودنی منو'],
        'restaurant.modifier.update' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ویرایش افزودنی منو'],
        'restaurant.modifier_group.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد گروه افزودنی منو'],
        'restaurant.modifier.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد افزودنی منو'],
        'restaurant.menu_state.transition' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'تغییر وضعیت پیکربندی منو'],
        'restaurant.menu_item.modifier_group.attach' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'اتصال گروه افزودنی به آیتم منو'],
        'restaurant.inventory.warehouse.set' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'تغییر انبار پیش‌فرض مواد اولیه شعبه'],
        'restaurant.order.kitchen.transition' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'به‌روزرسانی وضعیت آماده‌سازی سفارش'],
        'gaming.tariff.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد تعرفه بازی'],
        'gaming.tariff.update' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ویرایش تعرفه شعبه'],
        'gaming.tariff.status.set' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'فعال یا غیرفعال‌کردن تعرفه شعبه'],
        'gaming.time_package.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد بسته زمانی'],
        'gaming.catalog_service.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد خدمت جانبی'],
        'restaurant.reservation.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ایجاد رزرو رستوران'],
        'restaurant.reservation.confirm' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'تأیید رزرو و تخصیص میز'],
        'restaurant.reservation.arrive' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'ثبت حضور رزرو'],
        'gaming.reservation.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ایجاد رزرو مرکز بازی'],
        'gaming.reservation.confirm' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'تأیید رزرو و تخصیص ایستگاه'],
        'gaming.reservation.arrive' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'ثبت حضور رزرو'],
        'restaurant.waitlist.create' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'افزودن مهمان به صف انتظار رستوران'],
        'gaming.waitlist.create' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'افزودن بازیکن به صف انتظار'],
        'hospitality.housekeeping.task.transition' => ['module' => 'hospitality', 'permission' => 'hospitality.manage', 'service' => 'hospitality', 'title' => 'تغییر وضعیت وظیفه خانه‌داری'],
        'hospitality.housekeeping.task.assign' => ['module' => 'hospitality', 'permission' => 'hospitality.manage', 'service' => 'hospitality', 'title' => 'تخصیص مسئول وظیفه خانه‌داری'],
        'restaurant.waitlist.transition' => ['module' => 'restaurant', 'permission' => 'restaurant.manage', 'service' => 'restaurant', 'title' => 'تغییر وضعیت صف انتظار رستوران'],
        'gaming.waitlist.transition' => ['module' => 'gaming', 'permission' => 'gaming.manage', 'service' => 'gaming', 'title' => 'تغییر وضعیت صف انتظار مرکز بازی'],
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
        $scope = $trustedContext === [] ? null : $this->workspaceScope($trustedContext);
        if ($trustedContext !== [] && $scope === null) {
            return [];
        }

        $definitions = [];
        foreach (self::TOOLS as $key => $tool) {
            if ($trustedContext !== []) {
                [$actor, , $workspace] = $scope;
                try {
                    $this->profileAccess->assertSupportsModule($workspace, $tool['module']);
                    if ($this->branchId($tool['service'], (int) $workspace->getKey(), $actor) === null) {
                        continue;
                    }
                } catch (AuthorizationException|ModelNotFoundException|HttpExceptionInterface) {
                    continue;
                }
            }

            $definitions[] = [
                'key' => $key,
                'version' => '1.0.0',
                'title' => $tool['title'],
                'description' => (str_ends_with($key, '.transition')
                    || str_ends_with($key, '.update')
                    || str_ends_with($key, '.status.set')
                    || str_ends_with($key, '.confirm')
                    || str_ends_with($key, '.arrive')
                    || str_ends_with($key, '.assign')
                    || str_ends_with($key, '.attach')
                    ? 'Update an existing scoped operational record through the existing '
                    : 'Create a scoped operational record through the existing ').$tool['module'].' domain service. Requires explicit preview and approval; branch and workspace authorization are rechecked at execution.',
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
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        $tool = self::TOOLS[$toolKey] ?? null;
        if ($tool === null) {
            throw new AuthorizationException('The requested vertical action is unavailable.');
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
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
            'restaurant.dining_table.update' => $this->diningTablePreviewSubject($tenant, $workspace, $branchId, $arguments, true),
            'restaurant.dining_table.transition' => $this->diningTablePreviewSubject($tenant, $workspace, $branchId, $arguments, false),
            'gaming.station.create' => (string) $arguments['name'],
            'gaming.station.update' => $this->gamingStationPreviewSubject($tenant, $workspace, $branchId, $arguments, true),
            'gaming.station.transition' => $this->gamingStationPreviewSubject($tenant, $workspace, $branchId, $arguments, false),
            'hospitality.rate.create' => (string) $arguments['name'],
            'restaurant.menu_category.create' => (string) $arguments['name'],
            'restaurant.menu_item.create' => (string) $arguments['name'],
            'restaurant.menu_item.update' => (string) $arguments['name'],
            'restaurant.menu_category.update', 'restaurant.modifier_group.update', 'restaurant.modifier.update' => $this->menuEntityUpdatePreviewDetails($tenant, $workspace, $toolKey, $arguments)['subject_name'],
            'restaurant.modifier_group.create', 'restaurant.modifier.create' => (string) $arguments['name'],
            'restaurant.menu_state.transition' => $this->menuConfigurationPreviewSubject($tenant, $workspace, $arguments),
            'restaurant.menu_item.modifier_group.attach' => $this->menuItemModifierAttachmentPreviewSubject($tenant, $workspace, $arguments),
            'restaurant.inventory.warehouse.set' => $this->restaurantInventoryWarehousePreviewDetails($tenant, $workspace, $branchId, $arguments)['subject_name'],
            'restaurant.order.kitchen.transition' => $this->restaurantOrderKitchenPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.tariff.create' => (string) $arguments['name'],
            'gaming.reservation.confirm' => $this->gamingReservationConfirmPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.reservation.arrive' => $this->gamingReservationArrivePreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.waitlist.transition' => $this->gamingWaitlistTransitionPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.tariff.update' => $this->gamingTariffPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.tariff.status.set' => $this->gamingTariffPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.time_package.create' => (string) $arguments['name'],
            'gaming.catalog_service.create' => (string) $arguments['name'],
            'restaurant.reservation.create' => 'رزرو برای '.(int) $arguments['party_size'].' نفر در '.(string) $arguments['starts_at'],
            'restaurant.reservation.confirm' => $this->restaurantReservationConfirmPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'restaurant.reservation.arrive' => $this->restaurantReservationArrivePreviewSubject($tenant, $workspace, $branchId, $arguments),
            'gaming.reservation.create' => 'رزرو '.(string) $arguments['device_type'].' برای '.(int) $arguments['party_size'].' نفر در '.(string) $arguments['starts_at'],
            'restaurant.waitlist.create' => 'صف انتظار برای '.(int) $arguments['party_size'].' نفر',
            'gaming.waitlist.create' => 'صف انتظار '.(string) $arguments['device_type'].' برای '.(int) $arguments['party_size'].' نفر',
            'hospitality.housekeeping.task.transition' => 'وظیفه خانه‌داری شماره '.(int) $arguments['task_id'],
            'hospitality.housekeeping.task.assign' => $this->housekeepingTaskAssignmentPreviewSubject($tenant, $workspace, $branchId, $arguments),
            'restaurant.waitlist.transition' => 'نوبت صف انتظار رستوران شماره '.(int) $arguments['entry_id'],
            'gaming.waitlist.transition' => 'نوبت صف انتظار مرکز بازی شماره '.(int) $arguments['entry_id'],
            default => '',
        };
        $subject = trim($subject);
        if ($subject === '') {
            throw ValidationException::withMessages(['name' => 'عنوان رکورد الزامی است.']);
        }

        $updateDetails = in_array($toolKey, [
            'restaurant.menu_category.update',
            'restaurant.modifier_group.update',
            'restaurant.modifier.update',
        ], true)
            ? $this->menuEntityUpdatePreviewDetails($tenant, $workspace, $toolKey, $arguments)
            : null;

        $inventoryWarehouseDetails = $toolKey === 'restaurant.inventory.warehouse.set'
            ? $this->restaurantInventoryWarehousePreviewDetails($tenant, $workspace, $branchId, $arguments)
            : null;

        return [
            'operation' => $toolKey,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
            'summary' => mb_substr(
                $inventoryWarehouseDetails['summary'] ?? ($updateDetails['summary'] ?? ($tool['title'].' «'.$subject.'» در شعبه شماره '.$branchId)),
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
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        $tool = self::TOOLS[$toolKey] ?? null;
        if ($tool === null) {
            throw new AuthorizationException('The requested vertical action is unavailable.');
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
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
            'restaurant.dining_table.update' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->updateDiningTable(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['table_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    [
                        'area_id' => (int) $arguments['area_id'],
                        'table_number' => (string) $arguments['table_number'],
                        'capacity' => (int) $arguments['capacity'],
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['table_id'];
            })(),
            'restaurant.dining_table.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->transitionDiningTableStatus(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['table_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    (string) $arguments['next_status'],
                    $key,
                    (string) $arguments['reason'],
                );

                return (int) $arguments['table_id'];
            })(),
            'gaming.station.create' => $this->gaming->createStation($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'gaming.station.update' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->updateStation(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['station_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    [
                        'name' => (string) $arguments['name'],
                        'device_type' => (string) $arguments['device_type'],
                        'capacity' => (int) $arguments['capacity'],
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['station_id'];
            })(),
            'gaming.station.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->transitionStationStatus(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['station_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    (string) $arguments['next_status'],
                    (string) $arguments['reason'],
                    $key,
                );

                return (int) $arguments['station_id'];
            })(),
            'hospitality.rate.create' => $this->hospitality->createRate($workspaceId, $branchId, $actor, $arguments),
            'restaurant.menu_category.create' => $this->restaurant->createMenuCategory($workspaceId, $branchId, $actor, (string) $arguments['name'], (int) ($arguments['sort_order'] ?? 0)),
            'restaurant.menu_item.create' => $this->restaurant->createMenuItem($workspaceId, $branchId, $actor, $arguments),
            'restaurant.modifier_group.create' => $this->restaurant->createModifierGroup($workspaceId, $branchId, $actor, (string) $arguments['name'], (int) ($arguments['min_selections'] ?? 0), (int) $arguments['max_selections']),
            'restaurant.modifier.create' => $this->restaurant->createModifier($workspaceId, $branchId, $actor, (int) $arguments['group_id'], (string) $arguments['name'], (string) $arguments['price_delta']),
            'restaurant.order.kitchen.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->transitionOrder($workspaceId, $branchId, (int) $arguments['order_id'], $actor, [...$arguments, 'idempotency_key' => $key]);

                return (int) $arguments['order_id'];
            })(),
            'restaurant.menu_item.modifier_group.attach' => (function () use ($workspaceId, $branchId, $actor, $arguments): int {
                $this->restaurant->attachModifierGroup($workspaceId, $branchId, $actor, (int) $arguments['item_id'], (int) $arguments['group_id']);

                return (int) $arguments['item_id'];
            })(),
            'restaurant.inventory.warehouse.set' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->setInventoryWarehouse(
                    $workspaceId,
                    $branchId,
                    $actor,
                    (int) $arguments['warehouse_id'],
                    (int) $arguments['expected_revision'],
                    $key,
                );

                return $branchId;
            })(),
            'restaurant.menu_state.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->transitionMenuState($workspaceId, $branchId, $actor, (string) $arguments['subject_type'], (int) $arguments['subject_id'], (int) $arguments['expected_revision'], (string) $arguments['next_status'], $key);

                return (int) $arguments['subject_id'];
            })(),
            'restaurant.menu_item.update' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->updateMenuEntity(
                    $workspaceId,
                    $branchId,
                    $actor,
                    'menu_item',
                    (int) $arguments['item_id'],
                    (int) $arguments['expected_revision'],
                    [
                        'category_id' => (int) $arguments['category_id'],
                        'name' => (string) $arguments['name'],
                        'description' => (string) ($arguments['description'] ?? ''),
                        'price' => (string) $arguments['price'],
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['item_id'];
            })(),
            'restaurant.menu_category.update' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->updateMenuEntity(
                    $workspaceId,
                    $branchId,
                    $actor,
                    'menu_category',
                    (int) $arguments['category_id'],
                    (int) $arguments['expected_revision'],
                    [
                        'name' => (string) $arguments['name'],
                        'sort_order' => (int) $arguments['sort_order'],
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['category_id'];
            })(),
            'restaurant.modifier_group.update' => (function () use ($workspaceId, $branchId, $actor, $tenant, $workspace, $arguments, $key): int {
                $group = DB::table('restaurant_modifier_groups')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', (int) $arguments['group_id'])
                    ->first();
                if (! $group) {
                    throw ValidationException::withMessages(['group_id' => 'گروه افزودنی در این فضای کاری وجود ندارد.']);
                }

                $this->restaurant->updateMenuEntity(
                    $workspaceId,
                    $branchId,
                    $actor,
                    'modifier_group',
                    (int) $arguments['group_id'],
                    (int) $arguments['expected_revision'],
                    [
                        'name' => (string) $arguments['name'],
                        'min_selections' => (int) $group->min_selections,
                        'max_selections' => (int) $group->max_selections,
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['group_id'];
            })(),
            'restaurant.modifier.update' => (function () use ($workspaceId, $branchId, $actor, $tenant, $workspace, $arguments, $key): int {
                $modifier = DB::table('restaurant_modifiers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', (int) $arguments['modifier_id'])
                    ->first();
                if (! $modifier) {
                    throw ValidationException::withMessages(['modifier_id' => 'افزودنی در این فضای کاری وجود ندارد.']);
                }

                $this->restaurant->updateMenuEntity(
                    $workspaceId,
                    $branchId,
                    $actor,
                    'modifier',
                    (int) $arguments['modifier_id'],
                    (int) $arguments['expected_revision'],
                    [
                        'group_id' => (int) $modifier->group_id,
                        'name' => (string) $arguments['name'],
                        'price_delta' => (string) $arguments['price_delta'],
                        'idempotency_key' => $key,
                    ],
                );

                return (int) $arguments['modifier_id'];
            })(),
            'gaming.tariff.create' => $this->gaming->createTariff($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'gaming.tariff.update' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->updateTariff($workspaceId, $branchId, (int) $arguments['tariff_id'], $actor, (int) $arguments['expected_revision'], [...$arguments, 'idempotency_key' => $key]);

                return (int) $arguments['tariff_id'];
            })(),
            'gaming.tariff.status.set' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->setTariffStatus($workspaceId, $branchId, (int) $arguments['tariff_id'], $actor, (int) $arguments['expected_revision'], (string) $arguments['next_status'] === 'active', $key);

                return (int) $arguments['tariff_id'];
            })(),
            'gaming.time_package.create' => $this->gaming->createTimePackage($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'gaming.catalog_service.create' => $this->gaming->createCatalogService($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'restaurant.reservation.create' => $this->restaurant->createReservation($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'restaurant.reservation.confirm' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->confirmReservation(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['reservation_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    (int) $arguments['table_id'],
                    $key,
                );

                return (int) $arguments['reservation_id'];
            })(),
            'restaurant.reservation.arrive' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->transitionReservation(
                    $workspaceId,
                    $branchId,
                    (int) $arguments['reservation_id'],
                    $actor,
                    (int) $arguments['expected_revision'],
                    'arrived',
                    null,
                    $key,
                );

                return (int) $arguments['reservation_id'];
            })(),
            'gaming.reservation.create' => $this->gaming->createReservation($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'gaming.waitlist.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->transitionWaitlistEntry($workspaceId, $branchId, (int) $arguments['entry_id'], $actor, (int) $arguments['expected_revision'], (string) $arguments['next_status'], isset($arguments['station_id']) ? (int) $arguments['station_id'] : null, null, $key);

                return (int) $arguments['entry_id'];
            })(),
            'gaming.reservation.arrive' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->transitionReservation($workspaceId, $branchId, (int) $arguments['reservation_id'], $actor, (int) $arguments['expected_revision'], 'arrived', null, $key);

                return (int) $arguments['reservation_id'];
            })(),
            'gaming.reservation.confirm' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->confirmReservation($workspaceId, $branchId, (int) $arguments['reservation_id'], $actor, (int) $arguments['expected_revision'], (int) $arguments['station_id'], $key);

                return (int) $arguments['reservation_id'];
            })(),
            'restaurant.waitlist.create' => $this->restaurant->createWaitlistEntry($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'gaming.waitlist.create' => $this->gaming->createWaitlistEntry($workspaceId, $branchId, $actor, [...$arguments, 'idempotency_key' => $key]),
            'hospitality.housekeeping.task.assign' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key, $tenant, $workspace): int {
                $assigneeId = $this->resolveHousekeepingAssigneeId($tenant, $workspace, $branchId, (string) $arguments['assignee_name']);
                $this->hospitality->assignHousekeepingTask($workspaceId, $branchId, (int) $arguments['task_id'], $actor, (int) $arguments['expected_revision'], $assigneeId, $key);

                return (int) $arguments['task_id'];
            })(),
            'hospitality.housekeeping.task.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->hospitality->transitionHousekeepingTask($workspaceId, $branchId, (int) $arguments['task_id'], $actor, (int) $arguments['expected_revision'], (string) $arguments['next_status'], (string) $arguments['reason'], $key);

                return (int) $arguments['task_id'];
            })(),
            'restaurant.waitlist.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->restaurant->transitionWaitlistEntry($workspaceId, $branchId, (int) $arguments['entry_id'], $actor, (int) $arguments['expected_revision'], (string) $arguments['next_status'], (string) $arguments['reason'], $key);

                return (int) $arguments['entry_id'];
            })(),
            'gaming.waitlist.transition' => (function () use ($workspaceId, $branchId, $actor, $arguments, $key): int {
                $this->gaming->transitionWaitlistEntry($workspaceId, $branchId, (int) $arguments['entry_id'], $actor, (int) $arguments['expected_revision'], (string) $arguments['next_status'], null, (string) $arguments['reason'], $key);

                return (int) $arguments['entry_id'];
            })(),
            default => throw new AuthorizationException('The requested vertical action is unavailable.'),
        };

        $name = match ($toolKey) {
            'hospitality.room_type.create', 'restaurant.dining_area.create', 'gaming.station.create' => (string) $arguments['name'],
            'hospitality.room.create' => (string) $arguments['room_number'],
            'hospitality.housekeeping.task.create' => (string) $arguments['title'],
            'restaurant.dining_table.create', 'restaurant.dining_table.update' => (string) $arguments['table_number'],
            'gaming.station.update' => (string) $arguments['name'],
            'gaming.station.transition' => 'ایستگاه شماره '.(int) $recordId,
            'restaurant.dining_table.transition' => 'میز شماره '.(int) $recordId,
            'hospitality.rate.create' => (string) $arguments['name'],
            'restaurant.menu_category.create' => (string) $arguments['name'],
            'restaurant.menu_item.create' => (string) $arguments['name'],
            'restaurant.menu_item.update' => (string) $arguments['name'],
            'restaurant.modifier_group.create', 'restaurant.modifier.create' => (string) $arguments['name'],
            'restaurant.menu_state.transition' => match ($arguments['subject_type']) {
                'menu_category' => 'دسته منو', 'menu_item' => 'آیتم منو', 'modifier_group' => 'گروه افزودنی', default => 'افزودنی منو'
            },
            'restaurant.inventory.warehouse.set' => (string) DB::table('branches')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->where('id', $branchId)->value('name'),
            'restaurant.menu_item.modifier_group.attach' => $this->menuItemModifierAttachmentPreviewSubject($tenant, $workspace, $arguments),
            'restaurant.order.kitchen.transition' => 'سفارش آشپزخانه',
            'gaming.tariff.create', 'gaming.tariff.update' => (string) $arguments['name'],
            'gaming.tariff.status.set' => $this->gamingTariffName($tenant, $workspace, $branchId, (int) $recordId),
            'gaming.time_package.create' => (string) $arguments['name'],
            'gaming.catalog_service.create' => (string) $arguments['name'],
            'restaurant.reservation.create' => 'رزرو رستوران شماره '.(int) $recordId,
            'restaurant.reservation.confirm' => 'رزرو رستوران شماره '.(int) $recordId,
            'restaurant.reservation.arrive' => 'رزرو رستوران شماره '.(int) $recordId,
            'gaming.reservation.create' => 'رزرو مرکز بازی شماره '.(int) $recordId,
            'gaming.reservation.confirm' => 'رزرو مرکز بازی',
            'gaming.reservation.arrive' => 'رزرو مرکز بازی',
            'gaming.waitlist.transition' => 'نوبت صف انتظار',
            'restaurant.waitlist.create' => 'درخواست صف انتظار رستوران شماره '.(int) $recordId,
            'gaming.waitlist.create' => 'درخواست صف انتظار بازی شماره '.(int) $recordId,
            'hospitality.housekeeping.task.transition' => 'وظیفه خانه‌داری شماره '.(int) $recordId,
            'hospitality.housekeeping.task.assign' => 'وظیفه خانه‌داری',
            'restaurant.waitlist.transition' => 'نوبت صف انتظار رستوران شماره '.(int) $recordId,
            'gaming.waitlist.transition' => 'نوبت صف انتظار مرکز بازی شماره '.(int) $recordId,
            default => '',
        };

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr(trim($name), 0, 180, 'UTF-8'),
            'kind' => $tool['module'],
            'status' => (str_ends_with($toolKey, '.transition') || str_ends_with($toolKey, '.update') || str_ends_with($toolKey, '.status.set') || str_ends_with($toolKey, '.attach') || str_ends_with($toolKey, '.confirm') || str_ends_with($toolKey, '.assign') || str_ends_with($toolKey, '.arrive') || str_ends_with($toolKey, '.set')) ? 'updated' : (str_ends_with($toolKey, '.reservation.create') ? 'pending' : (str_ends_with($toolKey, '.waitlist.create') ? 'waiting' : 'created')),
        ];
    }

    private function gamingWaitlistTransitionPreviewSubject(Tenant $tenant, Workspace $workspace, int $branchId, array $arguments): string
    {
        $entry = DB::table('gaming_waitlist_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', (int) ($arguments['entry_id'] ?? 0))
            ->first();
        if (! $entry || (int) $entry->revision !== (int) ($arguments['expected_revision'] ?? 0) || (string) $entry->status !== (string) ($arguments['expected_status'] ?? '')) {
            throw ValidationException::withMessages(['expected_revision' => 'نوبت صف انتظار تغییر کرده است یا در شعبه فعال وجود ندارد.']);
        }
        $allowed = ['waiting' => ['ready'], 'ready' => ['assigned']];
        $next = (string) ($arguments['next_status'] ?? '');
        if (! in_array($next, $allowed[(string) $entry->status] ?? [], true)) {
            throw ValidationException::withMessages(['next_status' => 'فقط آماده‌سازی یا تخصیص نوبت مجاز است؛ لغو باید توسط کاربر انجام شود.']);
        }
        if ($next === 'assigned') {
            $station = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branchId)
                ->where('id', (int) ($arguments['station_id'] ?? 0))
                ->first();
            if (! $station || $station->status !== 'available' || $station->device_type !== $entry->device_type || (int) $station->capacity < (int) $entry->party_size) {
                throw ValidationException::withMessages(['station_id' => 'ایستگاه آزاد و سازگار با نوبت انتخاب نشده است.']);
            }
        } elseif (isset($arguments['station_id'])) {
            throw ValidationException::withMessages(['station_id' => 'ایستگاه فقط هنگام تخصیص نوبت ارسال می‌شود.']);
        }

        return 'نوبت صف انتظار';
    }

    private function gamingReservationArrivePreviewSubject(Tenant $tenant, Workspace $workspace, int $branchId, array $arguments): string
    {
        $reservation = DB::table('gaming_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', (int) ($arguments['reservation_id'] ?? 0))
            ->first();
        if (! $reservation || $reservation->status !== 'confirmed' || (int) $reservation->revision !== (int) ($arguments['expected_revision'] ?? 0)) {
            throw ValidationException::withMessages(['reservation_id' => 'فقط رزرو تأییدشده با نسخه فعلی قابل ثبت حضور است.']);
        }
        if ($reservation->starts_at > now()->utc() || $reservation->ends_at <= now()->utc()) {
            throw ValidationException::withMessages(['reservation_id' => 'ثبت حضور فقط در بازه زمانی رزرو مجاز است.']);
        }

        return 'رزرو مرکز بازی';
    }

    private function gamingReservationConfirmPreviewSubject(Tenant $tenant, Workspace $workspace, int $branchId, array $arguments): string
    {
        $reservation = DB::table('gaming_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', (int) ($arguments['reservation_id'] ?? 0))
            ->first();
        if (! $reservation || $reservation->status !== 'pending') {
            throw ValidationException::withMessages(['reservation_id' => 'فقط رزرو در انتظار همین شعبه قابل تأیید است.']);
        }
        if ((int) $reservation->revision !== (int) ($arguments['expected_revision'] ?? 0)) {
            throw ValidationException::withMessages(['expected_revision' => 'نسخه رزرو تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }
        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', (int) ($arguments['station_id'] ?? 0))
            ->first();
        if (! $station || $station->status !== 'available' || $station->device_type !== $reservation->device_type || (int) $station->capacity < (int) $reservation->party_size) {
            throw ValidationException::withMessages(['station_id' => 'ایستگاه آزاد و سازگار با رزرو انتخاب نشده است.']);
        }
        if ($reservation->preferred_station_id !== null && (int) $reservation->preferred_station_id !== (int) $station->id) {
            throw ValidationException::withMessages(['station_id' => 'رزرو دارای ایستگاه ترجیحی متفاوت است.']);
        }

        return 'رزرو مرکز بازی';
    }

    private function gamingTariffPreviewSubject(Tenant $tenant, Workspace $workspace, int $branchId, array $arguments): string
    {
        $tariff = DB::table('gaming_tariffs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', (int) ($arguments['tariff_id'] ?? 0))
            ->first();

        if (! $tariff) {
            throw ValidationException::withMessages(['tariff_id' => 'تعرفه انتخاب‌شده متعلق به این شعبه نیست. تعرفه‌های سراسری فقط از مسیر مدیریتی Workspace قابل تغییر هستند.']);
        }

        if ((int) $tariff->revision !== (int) ($arguments['expected_revision'] ?? 0)) {
            throw ValidationException::withMessages(['expected_revision' => 'نسخه تعرفه تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }

        return mb_substr((string) $tariff->name, 0, 120, 'UTF-8');
    }

    private function gamingTariffName(Tenant $tenant, Workspace $workspace, int $branchId, int $tariffId): string
    {
        return mb_substr((string) DB::table('gaming_tariffs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', $tariffId)
            ->value('name'), 0, 120, 'UTF-8');
    }

    private function gamingStationPreviewSubject(Tenant $tenant, Workspace $workspace, int $branchId, array $arguments, bool $updating): string
    {
        $stationId = (int) ($arguments['station_id'] ?? 0);
        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', $stationId)
            ->first();

        if (! $station) {
            throw ValidationException::withMessages(['station_id' => 'ایستگاه انتخاب‌شده در شعبه فعال وجود ندارد.']);
        }

        if ((int) $station->revision !== (int) ($arguments['expected_revision'] ?? 0)) {
            throw ValidationException::withMessages(['expected_revision' => 'نسخه ایستگاه تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }

        if ($updating && ! in_array((string) $station->status, ['available', 'needs_review', 'out_of_service'], true)) {
            throw ValidationException::withMessages(['station_id' => 'فقط ایستگاه بدون نشست فعال قابل ویرایش است.']);
        }

        if (! $updating) {
            $allowed = match ($station->status) {
                'available' => ['needs_review'],
                'needs_review' => ['available', 'out_of_service'],
                'out_of_service' => ['available'],
                default => [],
            };
            if (! in_array((string) ($arguments['next_status'] ?? ''), $allowed, true)) {
                throw ValidationException::withMessages(['next_status' => 'انتقال وضعیت انتخاب‌شده برای این ایستگاه مجاز نیست.']);
            }
        }

        return mb_substr((string) $station->name, 0, 120, 'UTF-8');
    }

    private function housekeepingTaskAssignmentPreviewSubject(Tenant $tenant, Workspace $workspace, int $branchId, array $arguments): string
    {
        $task = DB::table('hospitality_housekeeping_tasks')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', (int) ($arguments['task_id'] ?? 0))
            ->first();
        if (! $task || ! in_array((string) $task->status, ['pending', 'in_progress', 'inspection'], true)) {
            throw ValidationException::withMessages(['task_id' => 'فقط وظیفه باز همین شعبه قابل تخصیص است.']);
        }
        if ((int) $task->revision !== (int) ($arguments['expected_revision'] ?? 0)) {
            throw ValidationException::withMessages(['expected_revision' => 'نسخه وظیفه تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }
        $this->resolveHousekeepingAssigneeId($tenant, $workspace, $branchId, (string) ($arguments['assignee_name'] ?? ''));

        return 'وظیفه خانه‌داری';
    }

    private function resolveHousekeepingAssigneeId(Tenant $tenant, Workspace $workspace, int $branchId, string $assigneeName): int
    {
        $assigneeName = trim($assigneeName);
        if ($assigneeName === '') {
            throw ValidationException::withMessages(['assignee_name' => 'نام دقیق مسئول از فهرست کارکنان شعبه الزامی است.']);
        }
        $matches = DB::table('branch_memberships')
            ->join('workspace_user', function ($join): void {
                $join->on('workspace_user.user_id', '=', 'branch_memberships.user_id')
                    ->on('workspace_user.tenant_id', '=', 'branch_memberships.tenant_id')
                    ->on('workspace_user.workspace_id', '=', 'branch_memberships.workspace_id');
            })
            ->join('users', 'users.id', '=', 'branch_memberships.user_id')
            ->where('branch_memberships.tenant_id', $tenant->getKey())
            ->where('branch_memberships.workspace_id', $workspace->getKey())
            ->where('branch_memberships.branch_id', $branchId)
            ->where('branch_memberships.status', 'active')
            ->where('workspace_user.status', 'active')
            ->where('users.name', $assigneeName)
            ->orderBy('users.id')
            ->limit(2)
            ->get(['users.id']);
        if ($matches->count() !== 1) {
            throw ValidationException::withMessages(['assignee_name' => $matches->isEmpty() ? 'مسئول با این نام عضو فعال شعبه نیست.' : 'چند عضو با این نام وجود دارند؛ نام دقیق‌تری از فهرست کارکنان انتخاب کنید.']);
        }

        return (int) $matches->first()->id;
    }

    private function restaurantOrderKitchenPreviewSubject(Tenant $tenant, Workspace $workspace, int $branchId, array $arguments): string
    {
        $order = DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', (int) ($arguments['order_id'] ?? 0))
            ->first();

        if (! $order) {
            throw ValidationException::withMessages(['order_id' => 'سفارش انتخاب‌شده در شعبه فعال وجود ندارد.']);
        }

        if ((int) $order->revision !== (int) ($arguments['expected_revision'] ?? 0)
            || (string) $order->status !== (string) ($arguments['expected_status'] ?? '')) {
            throw ValidationException::withMessages(['expected_revision' => 'وضعیت یا نسخه سفارش تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }

        $allowed = ['submitted' => ['confirmed'], 'confirmed' => ['preparing'], 'preparing' => ['ready']];
        if (! in_array((string) ($arguments['next_status'] ?? ''), $allowed[(string) $order->status] ?? [], true)) {
            throw ValidationException::withMessages(['next_status' => 'فقط انتقال‌های آماده‌سازی سفارش مجاز هستند؛ تکمیل و لغو باید توسط کاربر انجام شود.']);
        }

        return 'سفارش آشپزخانه';
    }

    /**
     * @return array{subject_name: string, summary: string}
     */
    private function menuEntityUpdatePreviewDetails(
        Tenant $tenant,
        Workspace $workspace,
        string $toolKey,
        array $arguments,
    ): array {
        $definition = match ($toolKey) {
            'restaurant.menu_category.update' => [
                'table' => 'restaurant_menu_categories',
                'id_key' => 'category_id',
                'label' => 'دسته منو',
            ],
            'restaurant.modifier_group.update' => [
                'table' => 'restaurant_modifier_groups',
                'id_key' => 'group_id',
                'label' => 'گروه افزودنی',
            ],
            'restaurant.modifier.update' => [
                'table' => 'restaurant_modifiers',
                'id_key' => 'modifier_id',
                'label' => 'افزودنی منو',
            ],
            default => throw new AuthorizationException('The requested menu update is unavailable.'),
        };

        $record = DB::table($definition['table'])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', (int) ($arguments[$definition['id_key']] ?? 0))
            ->first();

        if (! $record) {
            throw ValidationException::withMessages([
                $definition['id_key'] => 'رکورد انتخاب‌شده در این فضای کاری وجود ندارد.',
            ]);
        }

        if ((int) $record->revision !== (int) ($arguments['expected_revision'] ?? 0)) {
            throw ValidationException::withMessages([
                'expected_revision' => 'نسخه رکورد تغییر کرده است؛ فهرست را تازه‌سازی کنید.',
            ]);
        }

        $name = trim((string) ($arguments['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'نام رکورد الزامی است.']);
        }

        $details = match ($toolKey) {
            'restaurant.menu_category.update' => (function () use ($arguments, $name, $record): array {
                $sortOrder = (int) ($arguments['sort_order'] ?? -1);
                if ($sortOrder < 0 || $sortOrder > 65535) {
                    throw ValidationException::withMessages(['sort_order' => 'ترتیب دسته‌بندی معتبر نیست.']);
                }

                return [
                    'subject_name' => $name,
                    'summary' => 'دسته منو «'.(string) $record->name.'» به «'.$name.'» تغییر می‌کند و ترتیب نمایش آن '.$sortOrder.' خواهد شد.',
                ];
            })(),
            'restaurant.modifier_group.update' => [
                'subject_name' => $name,
                'summary' => 'نام گروه افزودنی «'.(string) $record->name.'» به «'.$name.'» تغییر می‌کند؛ محدودیت‌های انتخاب فعلی حفظ می‌شوند.',
            ],
            'restaurant.modifier.update' => (function () use ($tenant, $workspace, $name, $record, $arguments): array {
                $group = DB::table('restaurant_modifier_groups')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', (int) $record->group_id)
                    ->where('status', 'active')
                    ->first();
                if (! $group) {
                    throw ValidationException::withMessages(['group_id' => 'گروه افزودنی فعال و معتبر انتخاب کنید.']);
                }

                $priceDelta = trim((string) ($arguments['price_delta'] ?? ''));
                if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $priceDelta)) {
                    throw ValidationException::withMessages(['price_delta' => 'مبلغ افزودنی معتبر نیست.']);
                }

                return [
                    'subject_name' => $name,
                    'summary' => 'نام افزودنی «'.(string) $record->name.'» به «'.$name.'» تغییر می‌کند؛ گروه «'.(string) $group->name.'» حفظ می‌شود و تغییر قیمت '.$priceDelta.' اعمال می‌شود.',
                ];
            })(),
        };

        return $details;
    }

    /**
     * @return array{subject_name: string, summary: string}
     */
    private function restaurantInventoryWarehousePreviewDetails(
        Tenant $tenant,
        Workspace $workspace,
        int $branchId,
        array $arguments,
    ): array {
        $expectedRevision = $arguments['expected_revision'] ?? null;
        $warehouseId = $arguments['warehouse_id'] ?? null;

        if (! is_int($expectedRevision) || $expectedRevision < 0 || ! is_int($warehouseId) || $warehouseId < 1) {
            throw ValidationException::withMessages([
                'expected_revision' => 'نسخه تنظیم انبار معتبر نیست.',
            ]);
        }

        $setting = DB::table('restaurant_inventory_settings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->first(['warehouse_id', 'revision']);

        $currentRevision = $setting === null ? 0 : (int) $setting->revision;
        if ($currentRevision !== $expectedRevision) {
            throw ValidationException::withMessages([
                'expected_revision' => 'تنظیم انبار تغییر کرده است؛ فهرست را تازه‌سازی کنید.',
            ]);
        }

        $targetWarehouse = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', $warehouseId)
            ->where('status', 'active')
            ->first(['id', 'name']);

        if (! $targetWarehouse) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'فقط انبار فعال متعلق به همین شعبه قابل انتخاب است.',
            ]);
        }

        $previousWarehouseName = 'بدون انبار پیش‌فرض';
        if ($setting !== null) {
            $previousWarehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branchId)
                ->where('id', (int) $setting->warehouse_id)
                ->first(['name']);
            if ($previousWarehouse !== null) {
                $previousWarehouseName = (string) $previousWarehouse->name;
            }
        }

        if ($setting !== null && (int) $setting->warehouse_id === $warehouseId) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'این انبار هم‌اکنون انبار پیش‌فرض همین شعبه است.',
            ]);
        }

        $branchName = (string) DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branchId)
            ->where('status', 'active')
            ->value('name');

        if ($branchName === '') {
            throw ValidationException::withMessages([
                'branch_id' => 'شعبه فعال در فضای کاری جاری پیدا نشد.',
            ]);
        }

        $targetName = mb_substr((string) $targetWarehouse->name, 0, 150, 'UTF-8');
        $branchLabel = mb_substr($branchName, 0, 150, 'UTF-8');

        return [
            'subject_name' => $branchLabel,
            'summary' => 'انبار پیش‌فرض مواد اولیه شعبه «'.$branchLabel.'» از «'.$previousWarehouseName.'» به «'.$targetName.'» تغییر می‌کند. نسخه فعلی تنظیم '.$currentRevision.' است. این عملیات فقط اتصال انبار را تغییر می‌دهد و موجودی کالا را جابه‌جا یا ثبت نمی‌کند.',
        ];
    }

    private function menuItemModifierAttachmentPreviewSubject(Tenant $tenant, Workspace $workspace, array $arguments): string
    {
        $item = DB::table('restaurant_menu_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', (int) ($arguments['item_id'] ?? 0))
            ->first();
        $group = DB::table('restaurant_modifier_groups')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', (int) ($arguments['group_id'] ?? 0))
            ->where('status', 'active')
            ->first();

        if (! $item || ! $group) {
            throw ValidationException::withMessages(['group_id' => 'آیتم منو یا گروه افزودنی فعال در این فضای کاری معتبر نیست.']);
        }

        return mb_substr((string) $item->name, 0, 120, 'UTF-8');
    }

    private function menuConfigurationPreviewSubject(Tenant $tenant, Workspace $workspace, array $arguments): string
    {
        $subjectType = (string) ($arguments['subject_type'] ?? '');
        $subjectId = (int) ($arguments['subject_id'] ?? 0);
        $definition = match ($subjectType) {
            'menu_category' => ['table' => 'restaurant_menu_categories', 'states' => ['active', 'inactive']],
            'menu_item' => ['table' => 'restaurant_menu_items', 'states' => ['available', 'unavailable']],
            'modifier_group' => ['table' => 'restaurant_modifier_groups', 'states' => ['active', 'inactive']],
            'modifier' => ['table' => 'restaurant_modifiers', 'states' => ['available', 'unavailable']],
            default => null,
        };

        if ($definition === null || ! in_array((string) ($arguments['next_status'] ?? ''), $definition['states'], true)) {
            throw ValidationException::withMessages(['subject_type' => 'نوع رکورد یا وضعیت انتخاب‌شده برای پیکربندی منو معتبر نیست.']);
        }

        $record = DB::table($definition['table'])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $subjectId)
            ->first();

        if (! $record) {
            throw ValidationException::withMessages(['subject_id' => 'رکورد انتخاب‌شده در این فضای کاری وجود ندارد.']);
        }

        if ((int) $record->revision !== (int) ($arguments['expected_revision'] ?? 0)) {
            throw ValidationException::withMessages(['expected_revision' => 'نسخه رکورد تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }

        return mb_substr((string) $record->name, 0, 120, 'UTF-8');
    }

    private function diningTablePreviewSubject(Tenant $tenant, Workspace $workspace, int $branchId, array $arguments, bool $updating): string
    {
        $tableId = (int) ($arguments['table_id'] ?? 0);
        $table = DB::table('restaurant_dining_tables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', $tableId)
            ->first();

        if (! $table) {
            throw ValidationException::withMessages(['table_id' => 'میز انتخاب‌شده در شعبه فعال وجود ندارد.']);
        }

        if ((int) $table->revision !== (int) ($arguments['expected_revision'] ?? 0)) {
            throw ValidationException::withMessages(['expected_revision' => 'نسخه میز تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }

        if ($updating && ! in_array((string) $table->status, ['available', 'out_of_service'], true)) {
            throw ValidationException::withMessages(['table_id' => 'فقط میز آزاد یا خارج از سرویس قابل ویرایش است.']);
        }

        if (! $updating) {
            $allowed = $table->status === 'available'
                ? ['out_of_service']
                : ($table->status === 'out_of_service' ? ['available'] : []);
            if (! in_array((string) ($arguments['next_status'] ?? ''), $allowed, true)) {
                throw ValidationException::withMessages(['next_status' => 'فقط میز آزاد و خارج از سرویس قابل تغییر وضعیت هستند.']);
            }
        }

        return 'میز شماره '.mb_substr((string) $table->table_number, 0, 40, 'UTF-8');
    }

    private function restaurantReservationConfirmPreviewSubject(Tenant $tenant, Workspace $workspace, int $branchId, array $arguments): string
    {
        $reservation = DB::table('restaurant_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', (int) ($arguments['reservation_id'] ?? 0))
            ->first();

        if (! $reservation || $reservation->status !== 'pending') {
            throw ValidationException::withMessages([
                'reservation_id' => 'فقط رزرو در انتظار همین شعبه قابل تأیید است.',
            ]);
        }

        if ((int) $reservation->revision !== (int) ($arguments['expected_revision'] ?? 0)) {
            throw ValidationException::withMessages([
                'expected_revision' => 'نسخه رزرو تغییر کرده است؛ فهرست را تازه‌سازی کنید.',
            ]);
        }

        $tableId = (int) ($arguments['table_id'] ?? 0);
        $table = DB::table('restaurant_dining_tables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', $tableId)
            ->first();

        if (! $table || $table->status !== 'available'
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

        return 'رزرو رستوران شماره '.(int) $reservation->id.' · میز '.mb_substr((string) $table->table_number, 0, 40, 'UTF-8');
    }

    private function restaurantReservationArrivePreviewSubject(Tenant $tenant, Workspace $workspace, int $branchId, array $arguments): string
    {
        $reservation = DB::table('restaurant_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchId)
            ->where('id', (int) ($arguments['reservation_id'] ?? 0))
            ->first();

        if (! $reservation || $reservation->status !== 'confirmed'
            || (int) $reservation->revision !== (int) ($arguments['expected_revision'] ?? 0)) {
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

        return 'رزرو رستوران شماره '.(int) $reservation->id;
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
            'hospitality.rate.create' => [
                'required' => ['room_type_id', 'name', 'nightly_rate', 'valid_from', 'minimum_nights', 'max_occupancy'],
                'properties' => [
                    'room_type_id' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'nightly_rate' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                    'valid_from' => ['type' => 'string', 'format' => 'date'],
                    'valid_until' => ['type' => 'string', 'format' => 'date'],
                    'minimum_nights' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365],
                    'max_occupancy' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 300],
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
            'restaurant.dining_table.update' => [
                'required' => ['table_id', 'expected_revision', 'area_id', 'table_number', 'capacity'],
                'properties' => [
                    'table_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'area_id' => ['type' => 'integer', 'minimum' => 1],
                    'table_number' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 40],
                    'capacity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                ],
            ],
            'restaurant.dining_table.transition' => [
                'required' => ['table_id', 'expected_revision', 'next_status', 'reason'],
                'properties' => [
                    'table_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'next_status' => ['type' => 'string', 'enum' => ['available', 'out_of_service']],
                    'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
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
            'gaming.station.update' => [
                'required' => ['station_id', 'expected_revision', 'name', 'device_type', 'capacity'],
                'properties' => [
                    'station_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'device_type' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{1,39}$'],
                    'capacity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                ],
            ],
            'gaming.station.transition' => [
                'required' => ['station_id', 'expected_revision', 'next_status', 'reason'],
                'properties' => [
                    'station_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'next_status' => ['type' => 'string', 'enum' => ['available', 'needs_review', 'out_of_service']],
                    'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
                ],
            ],
            'gaming.tariff.create' => [
                'required' => ['name', 'device_type', 'rate_amount', 'billing_unit_minutes', 'minimum_units', 'currency'],
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'device_type' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{1,39}$'],
                    'rate_amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                    'billing_unit_minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                    'minimum_units' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000],
                    'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                ],
            ],
            'gaming.tariff.update' => [
                'required' => ['tariff_id', 'expected_revision', 'name', 'device_type', 'rate_amount', 'billing_unit_minutes', 'minimum_units', 'currency'],
                'properties' => [
                    'tariff_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'device_type' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{1,39}$'],
                    'rate_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                    'billing_unit_minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                    'minimum_units' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000],
                    'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                ],
            ],
            'gaming.tariff.status.set' => [
                'required' => ['tariff_id', 'expected_revision', 'next_status'],
                'properties' => [
                    'tariff_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'next_status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                ],
            ],
            'gaming.reservation.confirm' => [
                'required' => ['reservation_id', 'expected_revision', 'station_id'],
                'properties' => [
                    'reservation_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'station_id' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'gaming.reservation.arrive' => [
                'required' => ['reservation_id', 'expected_revision'],
                'properties' => [
                    'reservation_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'gaming.time_package.create' => [
                'required' => ['tariff_id', 'name', 'included_minutes', 'package_price'],
                'properties' => [
                    'tariff_id' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'included_minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                    'package_price' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                ],
            ],
            'gaming.catalog_service.create' => [
                'required' => ['name', 'category', 'unit_name', 'unit_price'],
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'category' => ['type' => 'string', 'enum' => ['food', 'drink', 'accessory', 'rental', 'other']],
                    'unit_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 24],
                    'unit_price' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                ],
            ],
            'restaurant.reservation.create' => [
                'required' => ['guest_name', 'party_size', 'starts_at', 'ends_at'],
                'properties' => [
                    'guest_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160],
                    'contact' => ['type' => 'string', 'maxLength' => 80],
                    'party_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    'area_id' => ['type' => 'integer', 'minimum' => 1],
                    'starts_at' => ['type' => 'string', 'format' => 'date-time'],
                    'ends_at' => ['type' => 'string', 'format' => 'date-time'],
                    'source' => ['type' => 'string', 'enum' => ['direct', 'web', 'phone']],
                ],
            ],
            'restaurant.reservation.confirm' => [
                'required' => ['reservation_id', 'expected_revision', 'table_id'],
                'properties' => [
                    'reservation_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'table_id' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'restaurant.reservation.arrive' => [
                'required' => ['reservation_id', 'expected_revision'],
                'properties' => [
                    'reservation_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'gaming.reservation.create' => [
                'required' => ['guest_name', 'device_type', 'party_size', 'duration_minutes', 'starts_at'],
                'properties' => [
                    'guest_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160],
                    'contact' => ['type' => 'string', 'maxLength' => 80],
                    'device_type' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{1,39}$'],
                    'party_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    'duration_minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                    'starts_at' => ['type' => 'string', 'format' => 'date-time'],
                    'preferred_station_id' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'restaurant.waitlist.create' => [
                'required' => ['guest_name', 'party_size'],
                'properties' => [
                    'guest_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160],
                    'contact' => ['type' => 'string', 'maxLength' => 80],
                    'party_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    'area_id' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'gaming.waitlist.create' => [
                'required' => ['guest_name', 'device_type', 'party_size'],
                'properties' => [
                    'guest_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160],
                    'contact' => ['type' => 'string', 'maxLength' => 80],
                    'device_type' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{1,39}$'],
                    'party_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                ],
            ],
            'hospitality.housekeeping.task.assign' => [
                'required' => ['task_id', 'expected_revision', 'assignee_name'],
                'properties' => [
                    'task_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'assignee_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                ],
            ],
            'hospitality.housekeeping.task.transition' => [
                'required' => ['task_id', 'expected_revision', 'next_status', 'reason'],
                'properties' => [
                    'task_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'next_status' => ['type' => 'string', 'enum' => ['in_progress', 'inspection', 'completed']],
                    'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
                ],
            ],
            'restaurant.waitlist.transition' => [
                'required' => ['entry_id', 'expected_revision', 'next_status', 'reason'],
                'properties' => [
                    'entry_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'next_status' => ['type' => 'string', 'enum' => ['ready', 'cancelled']],
                    'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
                ],
            ],
            'gaming.waitlist.transition' => [
                'required' => ['entry_id', 'expected_revision', 'expected_status', 'next_status'],
                'properties' => [
                    'entry_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'expected_status' => ['type' => 'string', 'enum' => ['waiting', 'ready']],
                    'next_status' => ['type' => 'string', 'enum' => ['ready', 'assigned']],
                    'station_id' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'restaurant.menu_category.create' => ['required' => ['name'], 'properties' => ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120], 'sort_order' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000]]],
            'restaurant.menu_item.create' => ['required' => ['category_id', 'name', 'price'], 'properties' => ['category_id' => ['type' => 'integer', 'minimum' => 1], 'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180], 'price' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'], 'description' => ['type' => 'string', 'maxLength' => 1000]]],
            'restaurant.menu_item.update' => ['required' => ['item_id', 'expected_revision', 'category_id', 'name', 'price'], 'properties' => ['item_id' => ['type' => 'integer', 'minimum' => 1], 'expected_revision' => ['type' => 'integer', 'minimum' => 1], 'category_id' => ['type' => 'integer', 'minimum' => 1], 'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180], 'price' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'], 'description' => ['type' => 'string', 'maxLength' => 1000]]],
            'restaurant.menu_category.update' => ['required' => ['category_id', 'expected_revision', 'name', 'sort_order'], 'properties' => ['category_id' => ['type' => 'integer', 'minimum' => 1], 'expected_revision' => ['type' => 'integer', 'minimum' => 1], 'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120], 'sort_order' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 65535]]],
            'restaurant.modifier_group.update' => ['required' => ['group_id', 'expected_revision', 'name'], 'properties' => ['group_id' => ['type' => 'integer', 'minimum' => 1], 'expected_revision' => ['type' => 'integer', 'minimum' => 1], 'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120]]],
            'restaurant.modifier.update' => [
                'required' => ['modifier_id', 'expected_revision', 'name', 'price_delta'],
                'properties' => [
                    'modifier_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'price_delta' => [
                        'type' => 'string',
                        'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$',
                    ],
                ],
            ],
            'restaurant.modifier_group.create' => ['required' => ['name', 'max_selections'], 'properties' => ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120], 'min_selections' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 20], 'max_selections' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20]]],
            'restaurant.modifier.create' => ['required' => ['group_id', 'name', 'price_delta'], 'properties' => ['group_id' => ['type' => 'integer', 'minimum' => 1], 'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120], 'price_delta' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$']]],
            'restaurant.menu_state.transition' => ['required' => ['subject_type', 'subject_id', 'expected_revision', 'next_status'], 'properties' => ['subject_type' => ['type' => 'string', 'enum' => ['menu_category', 'menu_item', 'modifier_group', 'modifier']], 'subject_id' => ['type' => 'integer', 'minimum' => 1], 'expected_revision' => ['type' => 'integer', 'minimum' => 1], 'next_status' => ['type' => 'string', 'enum' => ['active', 'inactive', 'available', 'unavailable']]]],
            'restaurant.menu_item.modifier_group.attach' => ['required' => ['item_id', 'group_id'], 'properties' => ['item_id' => ['type' => 'integer', 'minimum' => 1], 'group_id' => ['type' => 'integer', 'minimum' => 1]]],
            'restaurant.inventory.warehouse.set' => ['required' => ['warehouse_id', 'expected_revision'], 'properties' => ['warehouse_id' => ['type' => 'integer', 'minimum' => 1], 'expected_revision' => ['type' => 'integer', 'minimum' => 0]]],
            'restaurant.order.kitchen.transition' => ['required' => ['order_id', 'expected_revision', 'expected_status', 'next_status'], 'properties' => ['order_id' => ['type' => 'integer', 'minimum' => 1], 'expected_revision' => ['type' => 'integer', 'minimum' => 1], 'expected_status' => ['type' => 'string', 'enum' => ['submitted', 'confirmed', 'preparing']], 'next_status' => ['type' => 'string', 'enum' => ['confirmed', 'preparing', 'ready']], 'reason' => ['type' => 'string', 'maxLength' => 500]]],
        ];

        $schema = $schemas[$key] ?? throw new AuthorizationException('The requested vertical action is unavailable.');

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => $schema['required'],
            'properties' => $schema['properties'],
        ];
    }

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
                'kind' => ['type' => 'string', 'enum' => ['hospitality', 'restaurant', 'gaming', 'reservation']],
                'status' => ['type' => 'string', 'enum' => ['created', 'pending', 'waiting', 'updated']],
            ],
        ];
    }
}
