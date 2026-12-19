<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\VerticalOperationsActionToolProvider;
use App\Ai\Actions\Providers\VerticalOperationsReadToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Gaming\GamingCenterService;
use App\Services\Hospitality\HospitalityService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Restaurant\RestaurantService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class VerticalOperationsActionToolProviderTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_every_registered_vertical_write_has_a_complete_input_schema(): void
    {
        $definitions = app(VerticalOperationsActionToolProvider::class)->definitions();

        $this->assertNotEmpty($definitions);

        foreach ($definitions as $definition) {
            $this->assertIsArray($definition['input_schema'] ?? null, $definition['key'].' must expose an input schema.');
            $this->assertSame('object', $definition['input_schema']['type'] ?? null);
            $this->assertFalse($definition['input_schema']['additionalProperties'] ?? true);
            $this->assertIsArray($definition['input_schema']['required'] ?? null);
            $this->assertIsArray($definition['input_schema']['properties'] ?? null);
            $this->assertNotEmpty($definition['input_schema']['required'], $definition['key'].' must declare required fields.');
        }
    }

    public function test_vertical_write_tools_are_profile_scoped_and_preview_only_until_approval(): void
    {
        $cases = [
            ['type' => 'hotel', 'key' => 'hospitality.room_type.create', 'other' => 'restaurant.dining_area.create', 'args' => ['name' => 'اتاق استاندارد', 'capacity' => 2]],
            ['type' => 'restaurant', 'key' => 'restaurant.dining_area.create', 'other' => 'gaming.station.create', 'args' => ['name' => 'سالن اصلی']],
            ['type' => 'gaming_center', 'key' => 'gaming.station.create', 'other' => 'hospitality.room.create', 'args' => ['name' => 'ایستگاه تست', 'device_type' => 'playstation', 'capacity' => 2]],
        ];

        foreach ($cases as $case) {
            [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext($case['type']);
            $provider = app(VerticalOperationsActionToolProvider::class);
            $definitions = $provider->definitions($context);
            $keys = array_column($definitions, 'key');

            $this->assertContains($case['key'], $keys);
            $this->assertNotContains($case['other'], $keys);
            $registryKeys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
            $this->assertContains($case['key'], $registryKeys);
            $this->assertNotContains($case['other'], $registryKeys);

            $before = [
                'rooms' => DB::table('hospitality_rooms')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
                'room_types' => DB::table('hospitality_room_types')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
                'dining_areas' => DB::table('restaurant_dining_areas')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
                'stations' => DB::table('gaming_stations')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
                'actions' => DB::table('ai_action_runs')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
            ];

            $preview = app(ToolRegistry::class)->preview($case['key'], $case['args'], $context);
            $this->assertSame($case['key'], $preview['operation']);
            $this->assertSame($workspace->name, $preview['workspace_name']);
            $this->assertStringContainsString((string) $branch->getKey(), $preview['summary']);

            $after = [
                'rooms' => DB::table('hospitality_rooms')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
                'room_types' => DB::table('hospitality_room_types')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
                'dining_areas' => DB::table('restaurant_dining_areas')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
                'stations' => DB::table('gaming_stations')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
                'actions' => DB::table('ai_action_runs')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
            ];

            $this->assertSame($before, $after, 'Preview must not mutate business or action records.');
        }
    }

    public function test_vertical_catalog_configuration_actions_have_profile_scoped_previews(): void
    {
        $cases = [
            [
                'type' => 'hotel',
                'actions' => [
                    ['hospitality.rate.create', ['room_type_id' => 1, 'name' => 'تعرفه پایه', 'nightly_rate' => '1000000', 'valid_from' => '2027-01-01', 'minimum_nights' => 1, 'max_occupancy' => 2]],
                    ['hospitality.housekeeping.task.transition', ['task_id' => 1, 'expected_revision' => 1, 'next_status' => 'in_progress', 'reason' => 'شروع کار']],
                ],
            ],
            [
                'type' => 'restaurant',
                'actions' => [
                    ['restaurant.menu_category.create', ['name' => 'غذاهای اصلی']],
                    ['restaurant.menu_item.create', ['category_id' => 1, 'name' => 'غذای آزمایشی', 'price' => '250000']],
                    ['restaurant.reservation.create', ['guest_name' => 'مهمان آزمایشی', 'party_size' => 3, 'starts_at' => '2027-01-03T18:00:00+03:30', 'ends_at' => '2027-01-03T19:00:00+03:30']],
                    ['restaurant.waitlist.create', ['guest_name' => 'مهمان صف آزمایشی', 'party_size' => 3]],
                    ['restaurant.waitlist.transition', ['entry_id' => 1, 'expected_revision' => 1, 'next_status' => 'ready', 'reason' => 'میز آماده شد']],
                ],
            ],
            [
                'type' => 'gaming_center',
                'actions' => [
                    ['gaming.tariff.create', ['name' => 'تعرفه تست', 'device_type' => 'playstation', 'rate_amount' => '50000', 'billing_unit_minutes' => 30, 'minimum_units' => 1, 'currency' => 'IRR']],
                    ['gaming.time_package.create', ['tariff_id' => 1, 'name' => 'بسته تست', 'included_minutes' => 60, 'package_price' => '90000']],
                    ['gaming.catalog_service.create', ['name' => 'نوشیدنی', 'category' => 'drink', 'unit_name' => 'عدد', 'unit_price' => '30000']],
                    ['gaming.reservation.create', ['guest_name' => 'بازیکن آزمایشی', 'device_type' => 'playstation', 'party_size' => 2, 'duration_minutes' => 60, 'starts_at' => '2027-01-03T18:00:00+03:30']],
                    ['gaming.waitlist.create', ['guest_name' => 'بازیکن صف آزمایشی', 'device_type' => 'playstation', 'party_size' => 2]],
                ],
            ],
        ];

        foreach ($cases as $case) {
            [, , , , $context] = $this->createBusinessContext($case['type']);
            $provider = app(VerticalOperationsActionToolProvider::class);
            $keys = array_column($provider->definitions($context), 'key');

            foreach ($case['actions'] as [$toolKey, $arguments]) {
                $this->assertContains($toolKey, $keys);
                $preview = app(ToolRegistry::class)->preview($toolKey, $arguments, $context);
                $this->assertSame($toolKey, $preview['operation']);
                $this->assertNotSame('', $preview['subject_name']);
                if (isset($arguments['guest_name'])) {
                    $this->assertStringNotContainsString($arguments['guest_name'], $preview['subject_name']);
                    $this->assertStringNotContainsString($arguments['guest_name'], $preview['summary']);
                }
            }
        }
    }

    public function test_restaurant_and_gaming_waitlist_writes_require_approval_and_are_idempotent(): void
    {
        $cases = [
            [
                'type' => 'restaurant',
                'tool' => 'restaurant.waitlist.create',
                'arguments' => ['guest_name' => 'مهمان صف چرخه', 'party_size' => 3],
                'table' => 'restaurant_waitlist_entries',
                'events' => 'restaurant_waitlist_events',
                'transition_tool' => 'restaurant.waitlist.transition',
            ],
            [
                'type' => 'gaming_center',
                'tool' => 'gaming.waitlist.create',
                'arguments' => ['guest_name' => 'بازیکن صف چرخه', 'device_type' => 'playstation', 'party_size' => 2],
                'table' => 'gaming_waitlist_entries',
                'events' => 'gaming_waitlist_events',
                'transition_tool' => 'gaming.waitlist.transition',
            ],
        ];

        foreach ($cases as $index => $case) {
            [, $tenant, $workspace, $branch, $context] = $this->createBusinessContext($case['type']);
            $action = app(ActionLifecycleService::class)->createPreview(
                $case['tool'],
                $case['arguments'],
                'vertical-waitlist-lifecycle-'.($index + 1).'-0001',
                $context,
            );

            $this->assertDatabaseMissing($case['table'], [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
            ]);

            app(ActionLifecycleService::class)->approve(
                (string) $action->public_id,
                (string) $action->snapshot_hash,
                $context,
            );
            $completed = app(ActionLifecycleService::class)->execute(
                (string) $action->public_id,
                (string) $action->snapshot_hash,
                $context,
            );

            $this->assertSame('completed', $completed->status);
            $this->assertDatabaseHas($case['table'], [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'status' => 'waiting',
            ]);

            $replayed = app(ActionLifecycleService::class)->execute(
                (string) $action->public_id,
                (string) $action->snapshot_hash,
                $context,
            );
            $this->assertSame('completed', $replayed->status);
            $this->assertSame(1, DB::table($case['table'])
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->count(), 'Replaying a completed action must not create a duplicate waitlist entry.');
            $entry = DB::table($case['table'])
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->first();

            $transitionArguments = [
                'entry_id' => (int) $entry->id,
                'expected_revision' => (int) $entry->revision,
            ] + ($case['transition_tool'] === 'gaming.waitlist.transition'
                ? [
                    'expected_status' => (string) $entry->status,
                    'next_status' => 'ready',
                ]
                : [
                    'next_status' => 'ready',
                    'reason' => 'نوبت آماده ارائه است',
                ]);

            $transition = app(ActionLifecycleService::class)->createPreview(
                $case['transition_tool'],
                $transitionArguments,
                'vertical-waitlist-transition-'.($index + 1).'-0001',
                $context,
            );

            $this->assertDatabaseHas($case['table'], [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'id' => $entry->id,
                'status' => 'waiting',
                'revision' => 1,
            ]);
            $this->assertDatabaseMissing($case['events'], [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'idempotency_key' => 'ai-action:'.$transition->public_id,
            ]);

            app(ActionLifecycleService::class)->approve(
                (string) $transition->public_id,
                (string) $transition->snapshot_hash,
                $context,
            );
            $completedTransition = app(ActionLifecycleService::class)->execute(
                (string) $transition->public_id,
                (string) $transition->snapshot_hash,
                $context,
            );

            $this->assertSame('completed', $completedTransition->status);
            $this->assertSame('updated', $completedTransition->result['status']);
            $this->assertDatabaseHas($case['table'], [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'id' => $entry->id,
                'status' => 'ready',
                'revision' => 2,
            ]);

            app(ActionLifecycleService::class)->execute(
                (string) $transition->public_id,
                (string) $transition->snapshot_hash,
                $context,
            );
            $this->assertSame(1, DB::table($case['events'])
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('idempotency_key', 'ai-action:'.$transition->public_id)
                ->count(), 'Replaying a completed transition must not duplicate the waitlist event.');
        }
    }

    public function test_housekeeping_transition_requires_approval_and_revision_checked_replay(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('hotel');
        $workspaceId = (int) $workspace->getKey();
        $branchId = (int) $branch->getKey();
        $hospitality = app(HospitalityService::class);

        $roomTypeId = $hospitality->createRoomType($workspaceId, $branchId, $owner, [
            'name' => 'اتاق خانه‌داری چرخه',
            'capacity' => 2,
        ]);
        $roomId = $hospitality->createRoom($workspaceId, $branchId, $owner, [
            'room_type_id' => $roomTypeId,
            'room_number' => 'HK-101',
        ]);
        $taskId = $hospitality->createHousekeepingTask($workspaceId, $branchId, $owner, [
            'room_id' => $roomId,
            'task_type' => 'cleaning',
            'priority' => 'normal',
            'title' => 'نظافت اتاق آزمایشی',
            'idempotency_key' => 'housekeeping-transition-task-0001',
        ]);

        $lifecycle = app(ActionLifecycleService::class);
        $action = $lifecycle->createPreview(
            'hospitality.housekeeping.task.transition',
            [
                'task_id' => $taskId,
                'expected_revision' => 1,
                'next_status' => 'in_progress',
                'reason' => 'شروع نظافت',
            ],
            'housekeeping-transition-preview-0001',
            $context,
        );

        $this->assertDatabaseHas('hospitality_housekeeping_tasks', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'id' => $taskId,
            'status' => 'pending',
            'revision' => 1,
        ]);
        $this->assertDatabaseMissing('hospitality_housekeeping_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'idempotency_key' => 'ai-action:'.$action->public_id,
        ]);

        $lifecycle->approve((string) $action->public_id, (string) $action->snapshot_hash, $context);
        $completed = $lifecycle->execute((string) $action->public_id, (string) $action->snapshot_hash, $context);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('updated', $completed->result['status']);
        $this->assertDatabaseHas('hospitality_housekeeping_tasks', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'id' => $taskId,
            'status' => 'in_progress',
            'revision' => 2,
        ]);

        $lifecycle->execute((string) $action->public_id, (string) $action->snapshot_hash, $context);
        $this->assertSame(1, DB::table('hospitality_housekeeping_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId)
            ->where('idempotency_key', 'ai-action:'.$action->public_id)
            ->count());
    }

    public function test_restaurant_menu_modifier_creation_and_menu_configuration_status_require_approval(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $definitions = app(VerticalOperationsActionToolProvider::class)->definitions($context);
        $keys = array_column($definitions, 'key');

        $this->assertContains('restaurant.modifier_group.create', $keys);
        $this->assertContains('restaurant.modifier.create', $keys);

        $lifecycle = app(ActionLifecycleService::class);
        $groupAction = $lifecycle->createPreview(
            'restaurant.modifier_group.create',
            ['name' => 'گروه افزودنی تست', 'min_selections' => 0, 'max_selections' => 3],
            'restaurant-modifier-group-create-0001',
            $context,
        );

        $this->assertSame('pending_approval', $groupAction->status);
        $this->assertDatabaseMissing('restaurant_modifier_groups', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'گروه افزودنی تست',
        ]);

        $lifecycle->approve((string) $groupAction->public_id, (string) $groupAction->snapshot_hash, $context);
        $createdGroup = $lifecycle->execute((string) $groupAction->public_id, (string) $groupAction->snapshot_hash, $context);
        $this->assertSame('completed', $createdGroup->status);
        $groupId = (int) $createdGroup->result['record_id'];

        $this->assertDatabaseHas('restaurant_modifier_groups', [
            'id' => $groupId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'گروه افزودنی تست',
            'min_selections' => 0,
            'max_selections' => 3,
            'status' => 'active',
        ]);

        $modifierAction = $lifecycle->createPreview(
            'restaurant.modifier.create',
            ['group_id' => $groupId, 'name' => 'پنیر اضافه', 'price_delta' => '45000'],
            'restaurant-modifier-create-0001',
            $context,
        );
        $this->assertSame('pending_approval', $modifierAction->status);
        $this->assertDatabaseMissing('restaurant_modifiers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'group_id' => $groupId,
            'name' => 'پنیر اضافه',
        ]);

        $lifecycle->approve((string) $modifierAction->public_id, (string) $modifierAction->snapshot_hash, $context);
        $createdModifier = $lifecycle->execute((string) $modifierAction->public_id, (string) $modifierAction->snapshot_hash, $context);
        $this->assertSame('completed', $createdModifier->status);
        $modifierId = (int) $createdModifier->result['record_id'];

        $this->assertDatabaseHas('restaurant_modifiers', [
            'id' => $modifierId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'group_id' => $groupId,
            'name' => 'پنیر اضافه',
            'price_delta' => '45000.0000',
            'currency' => DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency'),
            'is_available' => true,
        ]);

        $read = app(VerticalOperationsReadToolProvider::class);
        $groupRecords = $read->preview('vertical.records.read', [
            'module' => 'restaurant',
            'section' => 'modifier_groups',
            'limit' => 20,
        ], $context)['records'];
        $modifierRecords = $read->preview('vertical.records.read', [
            'module' => 'restaurant',
            'section' => 'modifiers',
            'limit' => 20,
        ], $context)['records'];

        $groupRecord = collect($groupRecords)->firstWhere('selector_id', $groupId);
        $modifierRecord = collect($modifierRecords)->firstWhere('selector_id', $modifierId);
        $this->assertSame($groupId, $groupRecord['selector_id']);
        $this->assertSame($groupId, $modifierRecord['group_selector_id']);

        $groupStatusAction = $lifecycle->createPreview(
            'restaurant.menu_state.transition',
            ['subject_type' => 'modifier_group', 'subject_id' => $groupId, 'expected_revision' => $groupRecord['revision'], 'next_status' => 'inactive'],
            'restaurant-modifier-group-status-0001',
            $context,
        );
        $lifecycle->approve((string) $groupStatusAction->public_id, (string) $groupStatusAction->snapshot_hash, $context);
        $inactiveGroup = $lifecycle->execute((string) $groupStatusAction->public_id, (string) $groupStatusAction->snapshot_hash, $context);
        $this->assertSame('completed', $inactiveGroup->status);
        $this->assertDatabaseHas('restaurant_modifier_groups', ['id' => $groupId, 'status' => 'inactive', 'revision' => $groupRecord['revision'] + 1]);

        $modifierStatusAction = $lifecycle->createPreview(
            'restaurant.menu_state.transition',
            ['subject_type' => 'modifier', 'subject_id' => $modifierId, 'expected_revision' => $modifierRecord['revision'], 'next_status' => 'unavailable'],
            'restaurant-modifier-status-0001',
            $context,
        );
        $lifecycle->approve((string) $modifierStatusAction->public_id, (string) $modifierStatusAction->snapshot_hash, $context);
        $inactiveModifier = $lifecycle->execute((string) $modifierStatusAction->public_id, (string) $modifierStatusAction->snapshot_hash, $context);
        $this->assertSame('completed', $inactiveModifier->status);
        $this->assertDatabaseHas('restaurant_modifiers', ['id' => $modifierId, 'is_available' => false, 'revision' => $modifierRecord['revision'] + 1]);

        $restaurant = app(RestaurantService::class);
        $categoryId = $restaurant->createMenuCategory((int) $workspace->getKey(), (int) $branch->getKey(), $owner, 'دسته چرخه وضعیت');
        $menuItemId = $restaurant->createMenuItem((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'category_id' => $categoryId,
            'name' => 'آیتم چرخه وضعیت',
            'price' => '125000',
        ]);
        $categoryRecords = $read->preview('vertical.records.read', ['module' => 'restaurant', 'section' => 'menu_categories', 'limit' => 20], $context)['records'];
        $menuRecords = $read->preview('vertical.records.read', ['module' => 'restaurant', 'section' => 'menu', 'limit' => 20], $context)['records'];
        $categoryRecord = collect($categoryRecords)->firstWhere('selector_id', $categoryId);
        $menuRecord = collect($menuRecords)->firstWhere('selector_id', $menuItemId);
        $this->assertNotNull($categoryRecord);
        $this->assertNotNull($menuRecord);

        $activeGroupId = $restaurant->createModifierGroup((int) $workspace->getKey(), (int) $branch->getKey(), $owner, 'گروه فعال اتصال', 0, 2);
        $activeGroupRecords = $read->preview('vertical.records.read', ['module' => 'restaurant', 'section' => 'modifier_groups', 'limit' => 20], $context)['records'];
        $activeGroupRecord = collect($activeGroupRecords)->firstWhere('selector_id', $activeGroupId);
        $this->assertNotNull($activeGroupRecord);
        $attach = $lifecycle->createPreview('restaurant.menu_item.modifier_group.attach', [
            'item_id' => $menuItemId,
            'group_id' => $activeGroupRecord['selector_id'],
        ], 'restaurant-menu-modifier-attach-0001', $context);
        $this->assertDatabaseMissing('restaurant_menu_item_modifier_groups', ['tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(), 'menu_item_id' => $menuItemId, 'group_id' => $activeGroupId]);
        $lifecycle->approve((string) $attach->public_id, (string) $attach->snapshot_hash, $context);
        $attached = $lifecycle->execute((string) $attach->public_id, (string) $attach->snapshot_hash, $context);
        $this->assertSame('completed', $attached->status);
        $this->assertDatabaseHas('restaurant_menu_item_modifier_groups', ['tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(), 'menu_item_id' => $menuItemId, 'group_id' => $activeGroupId]);

        $itemState = $lifecycle->createPreview('restaurant.menu_state.transition', [
            'subject_type' => 'menu_item',
            'subject_id' => $menuItemId,
            'expected_revision' => $menuRecord['revision'],
            'next_status' => 'unavailable',
        ], 'restaurant-menu-item-state-0001', $context);
        $lifecycle->approve((string) $itemState->public_id, (string) $itemState->snapshot_hash, $context);
        $itemStateDone = $lifecycle->execute((string) $itemState->public_id, (string) $itemState->snapshot_hash, $context);
        $this->assertSame('completed', $itemStateDone->status);
        $this->assertDatabaseHas('restaurant_menu_items', ['id' => $menuItemId, 'is_available' => false, 'revision' => $menuRecord['revision'] + 1]);

        $categoryState = $lifecycle->createPreview('restaurant.menu_state.transition', [
            'subject_type' => 'menu_category',
            'subject_id' => $categoryId,
            'expected_revision' => $categoryRecord['revision'],
            'next_status' => 'inactive',
        ], 'restaurant-menu-category-state-0001', $context);
        $lifecycle->approve((string) $categoryState->public_id, (string) $categoryState->snapshot_hash, $context);
        $categoryStateDone = $lifecycle->execute((string) $categoryState->public_id, (string) $categoryState->snapshot_hash, $context);
        $this->assertSame('completed', $categoryStateDone->status);
        $this->assertDatabaseHas('restaurant_menu_categories', ['id' => $categoryId, 'status' => 'inactive', 'revision' => $categoryRecord['revision'] + 1]);

        $replayed = $lifecycle->execute((string) $modifierAction->public_id, (string) $modifierAction->snapshot_hash, $context);
        $this->assertSame('completed', $replayed->status);
        $this->assertSame(1, DB::table('restaurant_modifiers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('group_id', $groupId)
            ->where('name', 'پنیر اضافه')
            ->count());
    }

    public function test_restaurant_menu_item_update_uses_opaque_read_selector_revision_and_approved_lifecycle(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $restaurant = app(RestaurantService::class);
        $categoryId = $restaurant->createMenuCategory(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'دسته آزمایشی',
        );
        $itemId = $restaurant->createMenuItem(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'category_id' => $categoryId,
                'name' => 'آیتم پیش از ویرایش',
                'price' => '120000',
                'description' => 'توضیح قبلی',
            ],
        );
        $item = DB::table('restaurant_menu_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $itemId)
            ->first();

        $details = app(VerticalOperationsReadToolProvider::class)->preview(
            'vertical.records.read',
            ['module' => 'restaurant', 'section' => 'menu', 'limit' => 20],
            $context,
        );
        $selector = collect($details['records'])->firstWhere('selector_id', $itemId);
        $this->assertIsArray($selector);
        $this->assertSame($categoryId, $selector['category_selector_id']);
        $this->assertSame((int) $item->revision, $selector['revision']);

        $tool = 'restaurant.menu_item.update';
        $arguments = [
            'item_id' => $itemId,
            'expected_revision' => (int) $item->revision,
            'category_id' => $categoryId,
            'name' => 'آیتم ویرایش‌شده',
            'description' => 'توضیح جدید',
            'price' => '135000',
        ];
        $definitions = app(VerticalOperationsActionToolProvider::class)->definitions($context);
        $this->assertContains($tool, array_column($definitions, 'key'));

        $action = app(ActionLifecycleService::class)->createPreview(
            $tool,
            $arguments,
            'restaurant-menu-item-update-0001',
            $context,
        );
        $this->assertSame('pending_approval', $action->status);
        $this->assertDatabaseHas('restaurant_menu_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $itemId,
            'name' => 'آیتم پیش از ویرایش',
            'revision' => $item->revision,
        ]);

        app(ActionLifecycleService::class)->approve(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );
        $completed = app(ActionLifecycleService::class)->execute(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completed->status);
        $this->assertSame('updated', $completed->result['status']);
        $this->assertDatabaseHas('restaurant_menu_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $itemId,
            'category_id' => $categoryId,
            'name' => 'آیتم ویرایش‌شده',
            'description' => 'توضیح جدید',
            'price' => '135000',
            'revision' => (int) $item->revision + 1,
        ]);
        $this->assertSame(1, DB::table('restaurant_configuration_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'ai-action:'.$action->public_id)
            ->count());

        $replayed = app(ActionLifecycleService::class)->execute(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );
        $this->assertSame('completed', $replayed->status);
        $this->assertSame(1, DB::table('restaurant_configuration_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'ai-action:'.$action->public_id)
            ->count());
    }

    public function test_vertical_write_tools_are_not_available_to_branch_members_without_manage_permission(): void
    {
        [, $tenant, $workspace, $branch] = $this->createBusinessContext('hotel');
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];

        $available = app(ToolRegistry::class)->availableTo($context);
        $keys = array_column($available, 'key');

        $this->assertNotContains('hospitality.room_type.create', $keys);
        $this->assertNotContains('hospitality.room.create', $keys);
        $this->assertNotContains('hospitality.housekeeping.task.create', $keys);

        $this->assertNotContains('hospitality.housekeeping.task.transition', $keys);

        foreach ([
            ['type' => 'restaurant', 'key' => 'restaurant.waitlist.transition'],
            ['type' => 'gaming_center', 'key' => 'gaming.waitlist.transition'],
        ] as $case) {
            [, $moduleTenant, $moduleWorkspace, $moduleBranch] = $this->createBusinessContext($case['type']);
            $moduleMember = User::factory()->create();
            $moduleTenant->users()->attach($moduleMember->getKey(), ['role' => 'member']);
            $moduleWorkspace->users()->attach($moduleMember->getKey(), [
                'tenant_id' => $moduleTenant->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
            DB::table('branch_memberships')->insert([
                'tenant_id' => $moduleTenant->getKey(),
                'workspace_id' => $moduleWorkspace->getKey(),
                'branch_id' => $moduleBranch->getKey(),
                'user_id' => $moduleMember->getKey(),
                'role' => 'employee',
                'status' => 'active',
                'is_default' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $moduleContext = [
                'user' => $moduleMember,
                'tenant' => $moduleTenant,
                'workspace' => $moduleWorkspace,
                'tenant_id' => (int) $moduleTenant->getKey(),
                'workspace_id' => (int) $moduleWorkspace->getKey(),
                'conversation_scope' => 'workspace',
            ];
            $moduleKeys = array_column(app(ToolRegistry::class)->availableTo($moduleContext), 'key');
            $this->assertNotContains($case['key'], $moduleKeys);
        }
    }

    /** @return array{0: User, 1: object, 2: object, 3: object, 4: array<string, mixed>} */
    public function test_vertical_transitions_reject_records_from_another_branch(): void
    {
        $cases = [
            [
                'business_type' => 'hotel',
                'tool_key' => 'hospitality.housekeeping.task.transition',
                'table' => 'hospitality_housekeeping_tasks',
                'status' => 'pending',
                'create' => function (User $owner, int $workspaceId, int $branchId): int {
                    $hospitality = app(HospitalityService::class);
                    $roomTypeId = $hospitality->createRoomType($workspaceId, $branchId, $owner, [
                        'name' => 'نوع اتاق شعبه دیگر',
                        'capacity' => 2,
                    ]);
                    $roomId = $hospitality->createRoom($workspaceId, $branchId, $owner, [
                        'room_type_id' => $roomTypeId,
                        'room_number' => 'FB-101',
                    ]);

                    return $hospitality->createHousekeepingTask($workspaceId, $branchId, $owner, [
                        'room_id' => $roomId,
                        'task_type' => 'cleaning',
                        'priority' => 'normal',
                        'title' => 'وظیفه شعبه دیگر',
                        'idempotency_key' => 'foreign-branch-housekeeping-0001',
                    ]);
                },
                'arguments' => fn (int $id): array => [
                    'task_id' => $id,
                    'expected_revision' => 1,
                    'next_status' => 'in_progress',
                    'reason' => 'تغییر وضعیت',
                ],
            ],
            [
                'business_type' => 'restaurant',
                'tool_key' => 'restaurant.waitlist.transition',
                'table' => 'restaurant_waitlist_entries',
                'status' => 'waiting',
                'create' => function (User $owner, int $workspaceId, int $branchId): int {
                    return app(RestaurantService::class)->createWaitlistEntry($workspaceId, $branchId, $owner, [
                        'guest_name' => 'مهمان شعبه دیگر',
                        'party_size' => 2,
                        'idempotency_key' => 'foreign-branch-restaurant-waitlist-0001',
                    ]);
                },
                'arguments' => fn (int $id): array => [
                    'entry_id' => $id,
                    'expected_revision' => 1,
                    'next_status' => 'ready',
                    'reason' => 'نوبت آماده است',
                ],
            ],
            [
                'business_type' => 'gaming_center',
                'tool_key' => 'gaming.waitlist.transition',
                'table' => 'gaming_waitlist_entries',
                'status' => 'waiting',
                'create' => function (User $owner, int $workspaceId, int $branchId): int {
                    return app(GamingCenterService::class)->createWaitlistEntry($workspaceId, $branchId, $owner, [
                        'guest_name' => 'بازیکن شعبه دیگر',
                        'device_type' => 'playstation',
                        'party_size' => 2,
                        'idempotency_key' => 'foreign-branch-gaming-waitlist-0001',
                    ]);
                },
                'arguments' => fn (int $id): array => [
                    'entry_id' => $id,
                    'expected_revision' => 1,
                    'expected_status' => 'waiting',
                    'next_status' => 'ready',
                ],
            ],
        ];

        foreach ($cases as $index => $case) {
            [$owner, $tenant, $workspace, $mainBranch, $context] = $this->createBusinessContext($case['business_type']);
            $workspaceId = (int) $workspace->getKey();
            $foreignBranch = app(CreateBranch::class)->execute($workspace, $owner, [
                'name' => 'شعبه خارجی '.$case['business_type'],
                'city' => 'تهران',
            ]);
            $recordId = $case['create']($owner, $workspaceId, (int) $foreignBranch->getKey());
            $arguments = $case['arguments']($recordId);

            $lifecycle = app(ActionLifecycleService::class);
            $previewRejected = false;

            try {
                $action = $lifecycle->createPreview(
                    $case['tool_key'],
                    $arguments,
                    'foreign-branch-transition-'.($index + 1).'-0001',
                    $context,
                );
            } catch (ValidationException $exception) {
                // Gaming validates the branch-owned waitlist record while building
                // the preview; rejecting earlier is preferable to persisting a
                // preview that can never be executed in this branch.
                if ($case['tool_key'] !== 'gaming.waitlist.transition') {
                    throw $exception;
                }

                $this->assertArrayHasKey('expected_revision', $exception->errors());
                $previewRejected = true;
            }

            if (! $previewRejected) {
                $lifecycle->approve((string) $action->public_id, (string) $action->snapshot_hash, $context);

                try {
                    $lifecycle->execute((string) $action->public_id, (string) $action->snapshot_hash, $context);
                    $this->fail('A vertical transition must not mutate a record owned by another branch.');
                } catch (HttpExceptionInterface $exception) {
                    $this->assertSame(404, $exception->getStatusCode());
                }
            }

            $this->assertDatabaseHas($case['table'], [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'branch_id' => $foreignBranch->getKey(),
                'id' => $recordId,
                'status' => $case['status'],
                'revision' => 1,
            ]);
            $this->assertNotSame((int) $mainBranch->getKey(), (int) $foreignBranch->getKey());
        }
    }

    public function test_restaurant_dining_table_update_and_status_are_revision_checked_and_approved(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $areaId = app(RestaurantService::class)->createDiningArea(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'سالن میزهای آزمایشی',
        );
        $tableId = app(RestaurantService::class)->createDiningTable(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            $areaId,
            'T-01',
            4,
        );
        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Dining table lifecycle',
        ]);
        $context['conversation_id'] = (int) $conversation->getKey();
        $context['conversation_tenant_id'] = (int) $tenant->getKey();
        $context['conversation_workspace_id'] = (int) $workspace->getKey();

        $readProvider = app(VerticalOperationsReadToolProvider::class);
        $areaRead = $readProvider->preview('vertical.records.read', [
            'module' => 'restaurant', 'section' => 'areas', 'limit' => 20,
        ], $context);
        $tableRead = $readProvider->preview('vertical.records.read', [
            'module' => 'restaurant', 'section' => 'tables', 'limit' => 20,
        ], $context);
        $areaSelector = collect($areaRead['records'])->firstWhere('area_id', $areaId);
        $tableSelector = collect($tableRead['records'])->firstWhere('table_id', $tableId);
        $this->assertIsArray($areaSelector);
        $this->assertIsArray($tableSelector);

        $table = DB::table('restaurant_dining_tables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('id', $tableId)
            ->first();

        $actions = app(ActionLifecycleService::class);
        $update = $actions->createPreview(
            'restaurant.dining_table.update',
            [
                'table_id' => $tableId,
                'expected_revision' => (int) $tableSelector['revision'],
                'area_id' => (int) $areaSelector['area_id'],
                'table_number' => 'T-02',
                'capacity' => 6,
            ],
            'restaurant-table-update-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $update->status);
        $actions->approve($update->public_id, $update->snapshot_hash, $context);
        $updated = $actions->execute($update->public_id, $update->snapshot_hash, $context);
        $this->assertSame('completed', $updated->status);

        $table = DB::table('restaurant_dining_tables')->where('id', $tableId)->first();
        $this->assertSame('T-02', $table->table_number);
        $this->assertSame(6, (int) $table->capacity);
        $this->assertSame(2, (int) $table->revision);

        $transition = $actions->createPreview(
            'restaurant.dining_table.transition',
            [
                'table_id' => $tableId,
                'expected_revision' => (int) $table->revision,
                'next_status' => 'out_of_service',
                'reason' => 'تعمیرات برنامه‌ریزی‌شده',
            ],
            'restaurant-table-status-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $transition->status);
        $actions->approve($transition->public_id, $transition->snapshot_hash, $context);
        $changed = $actions->execute($transition->public_id, $transition->snapshot_hash, $context);
        $this->assertSame('completed', $changed->status);

        $this->assertDatabaseHas('restaurant_dining_tables', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'id' => $tableId,
            'status' => 'out_of_service',
            'revision' => 3,
        ]);
        $this->assertSame(1, DB::table('restaurant_configuration_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('subject_type', 'dining_table_updated')
            ->where('subject_id', $tableId)
            ->count());
        $this->assertSame(1, DB::table('restaurant_configuration_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('subject_type', 'dining_table')
            ->where('subject_id', $tableId)
            ->count());
    }

    public function test_hospitality_housekeeping_assignment_uses_unique_active_branch_staff_name_and_approval(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('hotel');
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $hospitality = app(HospitalityService::class);
        $roomTypeId = $hospitality->createRoomType((int) $workspace->getKey(), (int) $branch->getKey(), $owner, ['name' => 'نوع اتاق تخصیص', 'capacity' => 2]);
        $roomId = $hospitality->createRoom((int) $workspace->getKey(), (int) $branch->getKey(), $owner, ['room_type_id' => $roomTypeId, 'room_number' => 'A-101']);
        $taskId = $hospitality->createHousekeepingTask((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'room_id' => $roomId,
            'task_type' => 'cleaning',
            'priority' => 'normal',
            'title' => 'نظافت اتاق آزمایشی',
            'idempotency_key' => 'hospitality-housekeeping-fixture-0001',
        ]);
        $read = app(VerticalOperationsReadToolProvider::class);
        $records = $read->preview('vertical.records.read', ['module' => 'hospitality', 'section' => 'housekeeping', 'limit' => 20], $context)['records'];
        $task = collect($records)->firstWhere('selector_id', $taskId);
        $this->assertNotNull($task);

        $lifecycle = app(ActionLifecycleService::class);
        $action = $lifecycle->createPreview('hospitality.housekeeping.task.assign', [
            'task_id' => $task['selector_id'],
            'expected_revision' => $task['revision'],
            'assignee_name' => $owner->name,
        ], 'hospitality-housekeeping-assign-0001', $context);
        $this->assertSame('pending_approval', $action->status);
        $this->assertDatabaseHas('hospitality_housekeeping_tasks', ['id' => $taskId, 'assignee_user_id' => null, 'revision' => $task['revision']]);
        $lifecycle->approve((string) $action->public_id, (string) $action->snapshot_hash, $context);
        $completed = $lifecycle->execute((string) $action->public_id, (string) $action->snapshot_hash, $context);
        $this->assertSame('completed', $completed->status);
        $this->assertDatabaseHas('hospitality_housekeeping_tasks', [
            'id' => $taskId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'assignee_user_id' => $owner->getKey(),
            'revision' => $task['revision'] + 1,
        ]);
    }

    public function test_gaming_waitlist_readiness_and_station_assignment_require_approval(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('gaming_center');
        $gaming = app(GamingCenterService::class);
        $stationId = $gaming->createStation((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'name' => 'ایستگاه صف انتظار',
            'device_type' => 'playstation',
            'capacity' => 2,
            'idempotency_key' => 'gaming-waitlist-station-fixture-0001',
        ]);
        $entryId = $gaming->createWaitlistEntry((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'guest_name' => 'مهمان صف انتظار',
            'device_type' => 'playstation',
            'party_size' => 2,
            'idempotency_key' => 'gaming-waitlist-fixture-0001',
        ]);
        $read = app(VerticalOperationsReadToolProvider::class);
        $lifecycle = app(ActionLifecycleService::class);
        $records = $read->preview('vertical.records.read', ['module' => 'gaming', 'section' => 'waitlist', 'limit' => 20], $context)['records'];
        $entry = collect($records)->firstWhere('selector_id', $entryId);
        $this->assertNotNull($entry);
        $this->assertArrayNotHasKey('guest_name', $entry);

        $ready = $lifecycle->createPreview('gaming.waitlist.transition', [
            'entry_id' => $entryId,
            'expected_revision' => $entry['revision'],
            'expected_status' => 'waiting',
            'next_status' => 'ready',
        ], 'gaming-waitlist-ready-0001', $context);
        $lifecycle->approve((string) $ready->public_id, (string) $ready->snapshot_hash, $context);
        $readyResult = $lifecycle->execute((string) $ready->public_id, (string) $ready->snapshot_hash, $context);
        $this->assertSame('completed', $readyResult->status);
        $this->assertDatabaseHas('gaming_waitlist_entries', ['id' => $entryId, 'status' => 'ready', 'revision' => $entry['revision'] + 1]);

        $records = $read->preview('vertical.records.read', ['module' => 'gaming', 'section' => 'waitlist', 'limit' => 20], $context)['records'];
        $entry = collect($records)->firstWhere('selector_id', $entryId);
        $assign = $lifecycle->createPreview('gaming.waitlist.transition', [
            'entry_id' => $entryId,
            'expected_revision' => $entry['revision'],
            'expected_status' => 'ready',
            'next_status' => 'assigned',
            'station_id' => $stationId,
        ], 'gaming-waitlist-assign-0001', $context);
        $lifecycle->approve((string) $assign->public_id, (string) $assign->snapshot_hash, $context);
        $assigned = $lifecycle->execute((string) $assign->public_id, (string) $assign->snapshot_hash, $context);
        $this->assertSame('completed', $assigned->status);
        $this->assertDatabaseHas('gaming_waitlist_entries', [
            'id' => $entryId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'status' => 'assigned',
            'station_id' => $stationId,
            'revision' => $entry['revision'] + 1,
        ]);
    }

    public function test_restaurant_menu_category_modifier_group_and_modifier_updates_require_approval(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $restaurant = app(RestaurantService::class);
        $workspaceId = (int) $workspace->getKey();
        $branchId = (int) $branch->getKey();

        $categoryId = $restaurant->createMenuCategory($workspaceId, $branchId, $owner, 'دسته قدیمی', 1);
        $groupId = $restaurant->createModifierGroup($workspaceId, $branchId, $owner, 'گروه قدیمی', 0, 2);
        $modifierId = $restaurant->createModifier($workspaceId, $branchId, $owner, $groupId, 'افزودنی قدیمی', '1000');

        $definitions = app(VerticalOperationsActionToolProvider::class)->definitions($context);
        $keys = array_column($definitions, 'key');
        $this->assertContains('restaurant.menu_category.update', $keys);
        $this->assertContains('restaurant.modifier_group.update', $keys);
        $this->assertContains('restaurant.modifier.update', $keys);

        $lifecycle = app(ActionLifecycleService::class);
        $cases = [
            [
                'key' => 'restaurant.menu_category.update',
                'arguments' => [
                    'category_id' => $categoryId,
                    'expected_revision' => 1,
                    'name' => 'دسته تازه',
                    'sort_order' => 8,
                ],
                'table' => 'restaurant_menu_categories',
                'id' => $categoryId,
                'expected' => ['name' => 'دسته تازه', 'sort_order' => 8],
                'idempotency' => 'restaurant-menu-category-update-0001',
                'summary' => 'ترتیب نمایش آن 8',
            ],
            [
                'key' => 'restaurant.modifier_group.update',
                'arguments' => [
                    'group_id' => $groupId,
                    'expected_revision' => 1,
                    'name' => 'گروه تازه',
                ],
                'table' => 'restaurant_modifier_groups',
                'id' => $groupId,
                'expected' => ['name' => 'گروه تازه', 'min_selections' => 0, 'max_selections' => 2],
                'idempotency' => 'restaurant-modifier-group-update-0001',
                'summary' => 'محدودیت‌های انتخاب فعلی حفظ می‌شوند',
            ],
            [
                'key' => 'restaurant.modifier.update',
                'arguments' => [
                    'modifier_id' => $modifierId,
                    'expected_revision' => 1,
                    'name' => 'افزودنی تازه',
                    'price_delta' => '2500',
                ],
                'table' => 'restaurant_modifiers',
                'id' => $modifierId,
                'expected' => ['name' => 'افزودنی تازه', 'group_id' => $groupId, 'price_delta' => '2500'],
                'idempotency' => 'restaurant-modifier-update-0001',
                'summary' => 'تغییر قیمت 2500',
            ],
        ];

        foreach ($cases as $case) {
            $action = $lifecycle->createPreview(
                $case['key'],
                $case['arguments'],
                $case['idempotency'],
                $context,
            );

            $this->assertSame('pending_approval', $action->status);
            $this->assertStringContainsString($case['summary'], $action->preview['summary']);

            $this->assertDatabaseMissing($case['table'], [
                'id' => $case['id'],
                ...$case['expected'],
            ]);

            $lifecycle->approve(
                (string) $action->public_id,
                (string) $action->snapshot_hash,
                $context,
            );
            $completed = $lifecycle->execute(
                (string) $action->public_id,
                (string) $action->snapshot_hash,
                $context,
            );

            $this->assertSame('completed', $completed->status);
            $this->assertDatabaseHas($case['table'], [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'id' => $case['id'],
                ...$case['expected'],
                'revision' => 2,
            ]);
        }

        $this->assertSame(1, DB::table('restaurant_configuration_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('subject_type', 'menu_category_updated')
            ->where('subject_id', $categoryId)
            ->count());
        $this->assertSame(1, DB::table('restaurant_configuration_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('subject_type', 'modifier_group_updated')
            ->where('subject_id', $groupId)
            ->count());
        $this->assertSame(1, DB::table('restaurant_configuration_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('subject_type', 'modifier_updated')
            ->where('subject_id', $modifierId)
            ->count());
    }

    public function test_restaurant_inventory_default_warehouse_change_requires_approval_and_preserves_stock(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $workspaceId = (int) $workspace->getKey();
        $branchId = (int) $branch->getKey();

        $warehouseId = app(SharedOperationsService::class)->storeWarehouse(
            $workspaceId,
            $owner,
            [
                'branch_id' => $branchId,
                'name' => 'انبار مواد اولیه شعبه',
            ],
        );

        $reader = app(VerticalOperationsReadToolProvider::class);
        $settings = $reader->preview('restaurant.inventory.settings.read', [], $context);

        $this->assertSame($workspace->name, $settings['workspace_name']);
        $this->assertSame($branch->name, $settings['branch_name']);
        $this->assertSame('', $settings['current_warehouse_name']);
        $this->assertSame(0, $settings['setting_revision']);
        $warehouseOption = collect($settings['warehouses'])->firstWhere('selector_id', $warehouseId);
        $this->assertNotNull($warehouseOption);
        $this->assertSame('انبار مواد اولیه شعبه', $warehouseOption['name']);

        $provider = app(VerticalOperationsActionToolProvider::class);
        $keys = array_column($provider->definitions($context), 'key');
        $this->assertContains('restaurant.inventory.warehouse.set', $keys);
        $this->assertContains('restaurant.inventory.settings.read', array_column($reader->definitions($context), 'key'));

        $stockCountBefore = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $lifecycle = app(ActionLifecycleService::class);
        $action = $lifecycle->createPreview(
            'restaurant.inventory.warehouse.set',
            [
                'warehouse_id' => $warehouseOption['selector_id'],
                'expected_revision' => $settings['setting_revision'],
            ],
            'restaurant-inventory-warehouse-default-0001',
            $context,
        );

        $this->assertSame('pending_approval', $action->status);
        $this->assertStringContainsString('انبار مواد اولیه شعبه', $action->preview['summary']);
        $this->assertDatabaseMissing('restaurant_inventory_settings', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchId,
        ]);

        $lifecycle->approve(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );
        $completed = $lifecycle->execute(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completed->status);
        $this->assertSame($branchId, (int) $completed->result['record_id']);
        $this->assertSame('updated', $completed->result['status']);
        $this->assertDatabaseHas('restaurant_inventory_settings', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'revision' => 1,
            'updated_by' => $owner->getKey(),
        ]);
        $this->assertDatabaseHas('restaurant_inventory_setting_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'from_warehouse_id' => null,
            'to_warehouse_id' => $warehouseId,
            'revision' => 1,
            'idempotency_key' => 'ai-action:'.$action->public_id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.inventory.warehouse_assigned',
        ]);
        $this->assertSame(
            $stockCountBefore,
            DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'Changing the default warehouse must not create or move stock balances.',
        );

        $replayed = $lifecycle->execute(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );
        $this->assertSame('completed', $replayed->status);
        $this->assertSame(1, DB::table('restaurant_inventory_setting_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'ai-action:'.$action->public_id)
            ->count());

        $freshSettings = $reader->preview('restaurant.inventory.settings.read', [], $context);
        $this->assertSame(1, $freshSettings['setting_revision']);
        $this->assertSame('انبار مواد اولیه شعبه', $freshSettings['current_warehouse_name']);

        $this->expectException(ValidationException::class);
        $lifecycle->createPreview(
            'restaurant.inventory.warehouse.set',
            [
                'warehouse_id' => $warehouseOption['selector_id'],
                'expected_revision' => 0,
            ],
            'restaurant-inventory-warehouse-default-stale-0001',
            $context,
        );
    }

    public function test_restaurant_inventory_warehouse_setting_rejects_warehouse_from_another_branch(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $workspaceId = (int) $workspace->getKey();
        $branchId = (int) $branch->getKey();

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه انبار جداگانه',
            'city' => 'تهران',
        ]);
        $foreignWarehouseId = app(SharedOperationsService::class)->storeWarehouse(
            $workspaceId,
            $owner,
            [
                'branch_id' => (int) $otherBranch->getKey(),
                'name' => 'انبار شعبه دیگر',
            ],
        );

        $reader = app(VerticalOperationsReadToolProvider::class);
        $settings = $reader->preview('restaurant.inventory.settings.read', [], $context);
        $visibleWarehouseIds = array_column($settings['warehouses'], 'selector_id');

        $this->assertNotContains($foreignWarehouseId, $visibleWarehouseIds);
        $this->assertSame($branch->name, $settings['branch_name']);

        try {
            app(ActionLifecycleService::class)->createPreview(
                'restaurant.inventory.warehouse.set',
                [
                    'warehouse_id' => $foreignWarehouseId,
                    'expected_revision' => $settings['setting_revision'],
                ],
                'restaurant-inventory-foreign-branch-0001',
                $context,
            );
            $this->fail('A warehouse belonging to another branch must not be selectable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('warehouse_id', $exception->errors());
        }

        $this->assertDatabaseMissing('restaurant_inventory_settings', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchId,
        ]);
    }

    public function test_restaurant_reservation_confirmation_and_arrival_require_approval_and_preserve_guest_privacy(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $restaurant = app(RestaurantService::class);
        $areaId = $restaurant->createDiningArea(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'سالن رزرو آزمایشی',
        );
        $tableId = $restaurant->createDiningTable(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            $areaId,
            'میز رزرو آزمایشی',
            4,
        );

        $startsAt = now()->addMinutes(15);
        $endsAt = (clone $startsAt)->addHour();
        $reservationId = $restaurant->createReservation(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'guest_name' => 'مهمان خصوصی رزرو',
                'contact' => 'private-restaurant-contact',
                'party_size' => 3,
                'area_id' => $areaId,
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
                'idempotency_key' => 'restaurant-reservation-fixture-0001',
            ],
        );

        $waitlistId = $restaurant->createWaitlistEntry(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'guest_name' => 'مهمان خصوصی صف',
                'contact' => 'private-waitlist-contact',
                'party_size' => 2,
                'area_id' => $areaId,
                'idempotency_key' => 'restaurant-waitlist-fixture-0001',
            ],
        );

        $read = app(VerticalOperationsReadToolProvider::class);
        $records = $read->preview('vertical.records.read', [
            'module' => 'restaurant',
            'section' => 'reservations',
            'limit' => 20,
        ], $context)['records'];
        $reservation = collect($records)->firstWhere('selector_id', $reservationId);

        $this->assertNotNull($reservation);
        $this->assertSame($reservationId, $reservation['selector_id']);
        $this->assertSame(1, $reservation['revision']);
        $this->assertArrayNotHasKey('guest_name', $reservation);
        $this->assertArrayNotHasKey('contact', $reservation);

        $waitlistRecords = $read->preview('vertical.records.read', [
            'module' => 'restaurant',
            'section' => 'waitlist',
            'limit' => 20,
        ], $context)['records'];
        $waitlist = collect($waitlistRecords)->firstWhere('selector_id', $waitlistId);

        $this->assertNotNull($waitlist);
        $this->assertSame($waitlistId, $waitlist['selector_id']);
        $this->assertSame(1, $waitlist['revision']);
        $this->assertArrayNotHasKey('guest_name', $waitlist);
        $this->assertArrayNotHasKey('contact', $waitlist);

        $definitions = app(VerticalOperationsActionToolProvider::class)->definitions($context);
        $keys = array_column($definitions, 'key');
        $this->assertContains('restaurant.reservation.confirm', $keys);
        $this->assertContains('restaurant.reservation.arrive', $keys);

        $confirmDefinition = collect($definitions)->firstWhere('key', 'restaurant.reservation.confirm');
        $this->assertSame(
            ['reservation_id', 'expected_revision', 'table_id'],
            $confirmDefinition['input_schema']['required'],
        );
        $this->assertFalse($confirmDefinition['input_schema']['additionalProperties']);

        $lifecycle = app(ActionLifecycleService::class);
        $smallTableId = $restaurant->createDiningTable(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            $areaId,
            'میز کوچک',
            2,
        );

        try {
            $lifecycle->createPreview('restaurant.reservation.confirm', [
                'reservation_id' => $reservation['selector_id'],
                'expected_revision' => $reservation['revision'],
                'table_id' => $smallTableId,
            ], 'restaurant-reservation-small-table-0001', $context);
            $this->fail('A table with insufficient capacity must not be previewed for this reservation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('table_id', $exception->errors());
        }

        $confirm = $lifecycle->createPreview('restaurant.reservation.confirm', [
            'reservation_id' => $reservation['selector_id'],
            'expected_revision' => $reservation['revision'],
            'table_id' => $tableId,
        ], 'restaurant-reservation-confirm-0001', $context);

        $this->assertSame('pending_approval', $confirm->status);
        $this->assertStringContainsString('میز رزرو آزمایشی', $confirm->preview['subject_name']);
        $this->assertStringNotContainsString('مهمان خصوصی رزرو', $confirm->preview['summary']);
        $this->assertStringNotContainsString('private-restaurant-contact', json_encode($confirm->preview, JSON_THROW_ON_ERROR));

        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $reservationId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'status' => 'pending',
            'revision' => $reservation['revision'],
            'table_id' => null,
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $tableId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'status' => 'available',
            'revision' => 1,
        ]);

        $lifecycle->approve((string) $confirm->public_id, (string) $confirm->snapshot_hash, $context);
        $confirmed = $lifecycle->execute((string) $confirm->public_id, (string) $confirm->snapshot_hash, $context);
        $this->assertSame('completed', $confirmed->status);
        $this->assertSame($reservationId, (int) $confirmed->result['record_id']);
        $this->assertArrayNotHasKey('guest_name', $confirmed->result);
        $this->assertArrayNotHasKey('contact', $confirmed->result);

        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $reservationId,
            'status' => 'confirmed',
            'table_id' => $tableId,
            'revision' => $reservation['revision'] + 1,
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $tableId,
            'status' => 'reserved',
            'revision' => 2,
        ]);

        $replayedConfirmation = $lifecycle->execute((string) $confirm->public_id, (string) $confirm->snapshot_hash, $context);
        $this->assertSame('completed', $replayedConfirmation->status);
        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $reservationId,
            'revision' => $reservation['revision'] + 1,
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $tableId,
            'revision' => 2,
        ]);

        $reservationRow = DB::table('restaurant_reservations')->where('id', $reservationId)->first();
        try {
            $lifecycle->createPreview('restaurant.reservation.arrive', [
                'reservation_id' => $reservationId,
                'expected_revision' => (int) $reservationRow->revision,
            ], 'restaurant-reservation-arrival-too-early-0001', $context);
            $this->fail('Arrival must not be previewed before the reservation window starts.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reservation_id', $exception->errors());
        }

        Carbon::setTestNow(Carbon::parse((string) $reservationRow->starts_at, 'UTC')->addMinute());
        try {
            $freshRecords = $read->preview('vertical.records.read', [
                'module' => 'restaurant',
                'section' => 'reservations',
                'limit' => 20,
            ], $context)['records'];
            $freshReservation = collect($freshRecords)->firstWhere('selector_id', $reservationId);

            $arrival = $lifecycle->createPreview('restaurant.reservation.arrive', [
                'reservation_id' => $reservationId,
                'expected_revision' => $freshReservation['revision'],
            ], 'restaurant-reservation-arrival-0001', $context);

            $this->assertSame('pending_approval', $arrival->status);
            $this->assertStringNotContainsString('مهمان خصوصی رزرو', $arrival->preview['summary']);
            $this->assertDatabaseHas('restaurant_reservations', [
                'id' => $reservationId,
                'status' => 'confirmed',
                'revision' => $freshReservation['revision'],
            ]);

            $lifecycle->approve((string) $arrival->public_id, (string) $arrival->snapshot_hash, $context);
            $arrived = $lifecycle->execute((string) $arrival->public_id, (string) $arrival->snapshot_hash, $context);
            $this->assertSame('completed', $arrived->status);

            $this->assertDatabaseHas('restaurant_reservations', [
                'id' => $reservationId,
                'status' => 'arrived',
                'table_id' => $tableId,
                'revision' => $freshReservation['revision'] + 1,
            ]);

            $replayedArrival = $lifecycle->execute((string) $arrival->public_id, (string) $arrival->snapshot_hash, $context);
            $this->assertSame('completed', $replayedArrival->status);
            $this->assertDatabaseHas('restaurant_reservations', [
                'id' => $reservationId,
                'status' => 'arrived',
                'revision' => $freshReservation['revision'] + 1,
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_gaming_reservation_confirmation_assigns_compatible_station_only_after_approval(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('gaming_center');
        $gaming = app(GamingCenterService::class);
        $stationId = $gaming->createStation((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'name' => 'ایستگاه رزرو',
            'device_type' => 'playstation',
            'capacity' => 2,
            'idempotency_key' => 'gaming-reservation-station-fixture-0001',
        ]);
        $reservationId = $gaming->createReservation((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'guest_name' => 'مهمان رزرو',
            'device_type' => 'playstation',
            'party_size' => 2,
            'duration_minutes' => 60,
            'starts_at' => now()->addMinutes(15)->toIso8601String(),
            'idempotency_key' => 'gaming-reservation-fixture-0001',
        ]);

        $read = app(VerticalOperationsReadToolProvider::class);
        $reservationRecords = $read->preview('vertical.records.read', ['module' => 'gaming', 'section' => 'reservations', 'limit' => 20], $context)['records'];
        $stationRecords = $read->preview('vertical.records.read', ['module' => 'gaming', 'section' => 'stations', 'limit' => 20], $context)['records'];
        $reservation = collect($reservationRecords)->firstWhere('selector_id', $reservationId);
        $station = collect($stationRecords)->firstWhere('station_id', $stationId);
        $this->assertNotNull($reservation);
        $this->assertNotNull($station);
        $this->assertArrayNotHasKey('guest_name', $reservation);

        $lifecycle = app(ActionLifecycleService::class);
        $action = $lifecycle->createPreview('gaming.reservation.confirm', [
            'reservation_id' => $reservation['selector_id'],
            'expected_revision' => $reservation['revision'],
            'station_id' => $station['station_id'],
        ], 'gaming-reservation-confirm-0001', $context);
        $this->assertSame('pending_approval', $action->status);
        $this->assertDatabaseHas('gaming_reservations', ['id' => $reservationId, 'status' => 'pending', 'station_id' => null]);
        $lifecycle->approve((string) $action->public_id, (string) $action->snapshot_hash, $context);
        $completed = $lifecycle->execute((string) $action->public_id, (string) $action->snapshot_hash, $context);
        $this->assertSame('completed', $completed->status);
        $this->assertDatabaseHas('gaming_reservations', [
            'id' => $reservationId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'status' => 'confirmed',
            'station_id' => $stationId,
            'revision' => $reservation['revision'] + 1,
        ]);

        $reservationRow = DB::table('gaming_reservations')->where('id', $reservationId)->first();
        Carbon::setTestNow(Carbon::parse($reservationRow->starts_at)->addMinute());
        try {
            $records = $read->preview('vertical.records.read', ['module' => 'gaming', 'section' => 'reservations', 'limit' => 20], $context)['records'];
            $current = collect($records)->firstWhere('selector_id', $reservationId);
            $arrival = $lifecycle->createPreview('gaming.reservation.arrive', [
                'reservation_id' => $reservationId,
                'expected_revision' => $current['revision'],
            ], 'gaming-reservation-arrival-0001', $context);
            $lifecycle->approve((string) $arrival->public_id, (string) $arrival->snapshot_hash, $context);
            $arrived = $lifecycle->execute((string) $arrival->public_id, (string) $arrival->snapshot_hash, $context);
            $this->assertSame('completed', $arrived->status);
            $this->assertDatabaseHas('gaming_reservations', ['id' => $reservationId, 'status' => 'arrived', 'revision' => $current['revision'] + 1]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_gaming_reports_read_returns_bounded_aggregate_data_with_permission_scope(): void
    {
        [, , , $branch, $context] = $this->createBusinessContext('gaming_center');
        $provider = app(VerticalOperationsReadToolProvider::class);
        $definitions = $provider->definitions($context);
        $definition = collect($definitions)->firstWhere('key', 'gaming.reports.read');
        $this->assertNotNull($definition);
        $report = $provider->preview('gaming.reports.read', [
            'from' => '2027-01-01',
            'to' => '2027-01-31',
        ], $context);
        $this->assertSame('gaming', $report['module']);
        $this->assertSame($branch->name, $report['branch_name']);
        $this->assertSame(0, $report['summary']['completedSessions']);
        $this->assertSame(0, $report['summary']['durationSeconds']);
        $this->assertSame(0, $report['summary']['matchResults']);
        $this->assertArrayNotHasKey('players', $report);
        $this->assertArrayNotHasKey('sessions', $report);

        $this->expectException(ValidationException::class);
        $provider->preview('gaming.reports.read', [
            'from' => '2027-01-01',
            'to' => '2027-05-01',
        ], $context);
    }

    public function test_restaurant_kitchen_progression_is_approved_and_excludes_completion_or_cancellation(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $restaurant = app(RestaurantService::class);
        $categoryId = $restaurant->createMenuCategory((int) $workspace->getKey(), (int) $branch->getKey(), $owner, 'دسته سفارش آشپزخانه');
        $menuItemId = $restaurant->createMenuItem((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'category_id' => $categoryId,
            'name' => 'آیتم سفارش آشپزخانه',
            'price' => '95000',
        ]);
        $orderId = $restaurant->createOrder((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'channel' => 'takeaway',
            'table_id' => null,
            'items' => [['menu_item_id' => $menuItemId, 'quantity' => 1]],
            'idempotency_key' => 'restaurant-kitchen-order-fixture-0001',
        ]);
        $read = app(VerticalOperationsReadToolProvider::class);
        $lifecycle = app(ActionLifecycleService::class);
        $records = $read->preview('vertical.records.read', ['module' => 'restaurant', 'section' => 'orders', 'limit' => 20], $context)['records'];
        $order = collect($records)->firstWhere('selector_id', $orderId);
        $this->assertNotNull($order);
        $this->assertSame('submitted', $order['status']);

        $tool = 'restaurant.order.kitchen.transition';
        $definition = collect(app(VerticalOperationsActionToolProvider::class)->definitions($context))->firstWhere('key', $tool);
        $this->assertNotNull($definition);
        $this->assertSame(['confirmed', 'preparing', 'ready'], $definition['input_schema']['properties']['next_status']['enum']);

        $transitions = [
            ['submitted', 'confirmed'],
            ['confirmed', 'preparing'],
            ['preparing', 'ready'],
        ];
        foreach ($transitions as $index => [$expected, $next]) {
            $records = $read->preview('vertical.records.read', ['module' => 'restaurant', 'section' => 'orders', 'limit' => 20], $context)['records'];
            $order = collect($records)->firstWhere('selector_id', $orderId);
            $action = $lifecycle->createPreview($tool, [
                'order_id' => $orderId,
                'expected_revision' => $order['revision'],
                'expected_status' => $expected,
                'next_status' => $next,
            ], 'restaurant-kitchen-transition-'.($index + 1).'-0001', $context);
            $this->assertSame('pending_approval', $action->status);
            $this->assertDatabaseHas('restaurant_orders', ['id' => $orderId, 'status' => $expected, 'revision' => $order['revision']]);
            $lifecycle->approve((string) $action->public_id, (string) $action->snapshot_hash, $context);
            $completed = $lifecycle->execute((string) $action->public_id, (string) $action->snapshot_hash, $context);
            $this->assertSame('completed', $completed->status);
            $this->assertDatabaseHas('restaurant_orders', ['id' => $orderId, 'status' => $next, 'revision' => $order['revision'] + 1]);
        }

        $this->assertDatabaseHas('restaurant_orders', ['id' => $orderId, 'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(), 'branch_id' => $branch->getKey(), 'status' => 'ready']);
    }

    public function test_gaming_branch_tariff_update_and_status_are_approved_revision_checked_and_readable(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('gaming_center');
        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');
        $lifecycle = app(ActionLifecycleService::class);
        $create = $lifecycle->createPreview(
            'gaming.tariff.create',
            ['name' => 'تعرفه آزمایشی', 'device_type' => 'playstation', 'rate_amount' => '60000', 'billing_unit_minutes' => 30, 'minimum_units' => 1, 'currency' => $currency],
            'gaming-tariff-create-lifecycle-0001',
            $context,
        );
        $this->assertSame('pending_approval', $create->status);
        $this->assertDatabaseMissing('gaming_tariffs', ['tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(), 'name' => 'تعرفه آزمایشی']);
        $lifecycle->approve((string) $create->public_id, (string) $create->snapshot_hash, $context);
        $created = $lifecycle->execute((string) $create->public_id, (string) $create->snapshot_hash, $context);
        $this->assertSame('completed', $created->status);
        $tariffId = (int) $created->result['record_id'];

        $read = app(VerticalOperationsReadToolProvider::class);
        $records = $read->preview('vertical.records.read', ['module' => 'gaming', 'section' => 'catalog', 'limit' => 30], $context)['records'];
        $tariff = collect($records)->firstWhere('selector_id', $tariffId);
        $this->assertNotNull($tariff);
        $this->assertSame((int) $branch->getKey(), $tariff['branch_id']);

        $update = $lifecycle->createPreview(
            'gaming.tariff.update',
            ['tariff_id' => $tariffId, 'expected_revision' => $tariff['revision'], 'name' => 'تعرفه ویرایش‌شده', 'device_type' => 'playstation', 'rate_amount' => '75000', 'billing_unit_minutes' => 30, 'minimum_units' => 2, 'currency' => $currency],
            'gaming-tariff-update-lifecycle-0001',
            $context,
        );
        $this->assertDatabaseHas('gaming_tariffs', ['id' => $tariffId, 'name' => 'تعرفه آزمایشی', 'revision' => $tariff['revision']]);
        $lifecycle->approve((string) $update->public_id, (string) $update->snapshot_hash, $context);
        $updated = $lifecycle->execute((string) $update->public_id, (string) $update->snapshot_hash, $context);
        $this->assertSame('completed', $updated->status);
        $this->assertDatabaseHas('gaming_tariffs', [
            'id' => $tariffId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => 'تعرفه ویرایش‌شده',
            'rate_amount' => '75000.0000',
            'minimum_units' => 2,
            'revision' => $tariff['revision'] + 1,
        ]);

        $records = $read->preview('vertical.records.read', ['module' => 'gaming', 'section' => 'catalog', 'limit' => 30], $context)['records'];
        $tariff = collect($records)->firstWhere('selector_id', $tariffId);
        $status = $lifecycle->createPreview(
            'gaming.tariff.status.set',
            ['tariff_id' => $tariffId, 'expected_revision' => $tariff['revision'], 'next_status' => 'inactive'],
            'gaming-tariff-status-lifecycle-0001',
            $context,
        );
        $lifecycle->approve((string) $status->public_id, (string) $status->snapshot_hash, $context);
        $deactivated = $lifecycle->execute((string) $status->public_id, (string) $status->snapshot_hash, $context);
        $this->assertSame('completed', $deactivated->status);
        $this->assertDatabaseHas('gaming_tariffs', ['id' => $tariffId, 'is_active' => false, 'revision' => $tariff['revision'] + 1]);

        $records = $read->preview('vertical.records.read', ['module' => 'gaming', 'section' => 'catalog', 'limit' => 30], $context)['records'];
        $inactiveTariff = collect($records)->firstWhere('selector_id', $tariffId);
        $this->assertNotNull($inactiveTariff, 'Managers must be able to read inactive tariffs to reactivate them safely.');
        $this->assertFalse($inactiveTariff['is_active']);
    }

    public function test_gaming_station_update_and_status_are_revision_checked_and_approved(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('gaming_center');
        $stationId = app(GamingCenterService::class)->createStation(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'name' => 'ایستگاه اولیه',
                'device_type' => 'playstation',
                'capacity' => 2,
                'idempotency_key' => 'gaming-station-fixture-create-0001',
            ],
        );
        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Gaming station lifecycle',
        ]);
        $context['conversation_id'] = (int) $conversation->getKey();
        $context['conversation_tenant_id'] = (int) $tenant->getKey();
        $context['conversation_workspace_id'] = (int) $workspace->getKey();

        $stationRead = app(VerticalOperationsReadToolProvider::class)->preview(
            'vertical.records.read',
            ['module' => 'gaming', 'section' => 'stations', 'limit' => 20],
            $context,
        );
        $stationSelector = collect($stationRead['records'])->firstWhere('station_id', $stationId);
        $this->assertIsArray($stationSelector);

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('id', $stationId)
            ->first();

        $actions = app(ActionLifecycleService::class);
        $update = $actions->createPreview(
            'gaming.station.update',
            [
                'station_id' => $stationId,
                'expected_revision' => (int) $stationSelector['revision'],
                'name' => 'ایستگاه به‌روزشده',
                'device_type' => 'playstation',
                'capacity' => 4,
            ],
            'gaming-station-update-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $update->status);
        $actions->approve($update->public_id, $update->snapshot_hash, $context);
        $updated = $actions->execute($update->public_id, $update->snapshot_hash, $context);
        $this->assertSame('completed', $updated->status);

        $station = DB::table('gaming_stations')->where('id', $stationId)->first();
        $this->assertSame('ایستگاه به‌روزشده', $station->name);
        $this->assertSame(4, (int) $station->capacity);
        $this->assertSame(2, (int) $station->revision);

        $transition = $actions->createPreview(
            'gaming.station.transition',
            [
                'station_id' => $stationId,
                'expected_revision' => (int) $station->revision,
                'next_status' => 'needs_review',
                'reason' => 'بازبینی دوره‌ای',
            ],
            'gaming-station-status-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $transition->status);
        $actions->approve($transition->public_id, $transition->snapshot_hash, $context);
        $changed = $actions->execute($transition->public_id, $transition->snapshot_hash, $context);
        $this->assertSame('completed', $changed->status);

        $this->assertDatabaseHas('gaming_stations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'id' => $stationId,
            'status' => 'needs_review',
            'revision' => 3,
        ]);
        $this->assertSame(1, DB::table('gaming_station_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('station_id', $stationId)
            ->count());
    }

    private function createBusinessContext(string $businessType): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ابزار '.$businessType],
            ['name' => 'سازمان ابزار '.$businessType, 'business_type' => $businessType],
        );
        $this->workspaceContext->set($workspace);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی '.$businessType,
            'city' => 'تهران',
            'is_main' => true,
        ]);

        return [
            $owner,
            $tenant,
            $workspace,
            $branch,
            [
                'request_id' => 'vertical-action-provider-test-'.$businessType,
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
            ],
        ];
    }
}
