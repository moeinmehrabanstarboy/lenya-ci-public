<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\VerticalOperationsReadToolProvider;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceRole;
use App\Services\Gaming\GamingCenterService;
use App\Services\Hospitality\HospitalityService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Operations\StoreCatalogExtensionService;
use App\Services\Restaurant\RestaurantService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class VerticalOperationsReadToolTest extends TestCase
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

    public function test_vertical_read_tools_are_available_only_for_the_active_profile_and_return_bounded_summaries(): void
    {
        $provider = app(VerticalOperationsReadToolProvider::class);

        $cases = [
            [
                'business_type' => 'hotel',
                'tool_key' => 'hospitality.overview.read',
                'module' => 'hospitality',
                'expected_key' => 'rooms',
                'detail_section' => 'reservations',
            ],
            [
                'business_type' => 'restaurant',
                'tool_key' => 'restaurant.overview.read',
                'module' => 'restaurant',
                'expected_key' => 'orders',
                'detail_section' => 'menu',
            ],
            [
                'business_type' => 'gaming_center',
                'tool_key' => 'gaming.overview.read',
                'module' => 'gaming',
                'expected_key' => 'sessions',
                'detail_section' => 'stations',
            ],
        ];

        foreach ($cases as $case) {
            [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext(
                $case['business_type'],
            );

            $definitions = $provider->definitions($context);
            $keys = array_column($definitions, 'key');

            $this->assertContains($case['tool_key'], $keys);
            $this->assertContains('vertical.records.read', $keys);
            $profileReportKey = match ($case['module']) {
                'hospitality' => 'hospitality.reports.read',
                'restaurant' => 'restaurant.reports.read',
                'gaming' => 'gaming.reports.read',
            };
            $profileAvailabilityKeys = match ($case['module']) {
                'hospitality' => [
                    'hospitality.availability.read',
                    'hospitality.calendar.availability.read',
                ],
                'restaurant' => ['restaurant.table.availability.read'],
                'gaming' => ['gaming.station.availability.read'],
            };

            $this->assertContains('workspace.branch.reports.read', $keys);
            $this->assertContains($profileReportKey, $keys);
            foreach ($profileAvailabilityKeys as $availabilityKey) {
                $this->assertContains($availabilityKey, $keys);
            }

            $otherProfileKeys = [
                'hospitality.overview.read',
                'restaurant.overview.read',
                'gaming.overview.read',
                'hospitality.availability.read',
                'hospitality.calendar.availability.read',
                'restaurant.table.availability.read',
                'gaming.station.availability.read',
                'hospitality.reports.read',
                'restaurant.reports.read',
                'gaming.reports.read',
            ];
            foreach ($otherProfileKeys as $profileKey) {
                $belongsToCurrentProfile = $profileKey === $case['tool_key']
                    || $profileKey === $profileReportKey
                    || in_array($profileKey, $profileAvailabilityKeys, true);
                if (! $belongsToCurrentProfile) {
                    $this->assertNotContains($profileKey, $keys);
                }
            }

            $this->assertNotContains('store.reports.read', $keys);

            $detailDefinition = collect($definitions)->firstWhere('key', 'vertical.records.read');
            $this->assertIsArray($detailDefinition);
            $this->assertSame(
                [$case['module']],
                $detailDefinition['parameters']['properties']['module']['enum'],
            );
            $this->assertContains(
                $case['detail_section'],
                $detailDefinition['parameters']['properties']['section']['enum'],
            );

            $before = [
                'branches' => DB::table('branches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
                'audit_events' => DB::table('audit_events')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
                'actions' => DB::table('ai_action_runs')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
            ];

            $summary = $provider->preview($case['tool_key'], [], $context);

            $this->assertSame($case['module'], $summary['module']);
            $this->assertSame($workspace->name, $summary['workspace_name']);
            $this->assertSame($branch->name, $summary['branch_name']);
            $this->assertArrayHasKey($case['expected_key'], $summary);
            $this->assertArrayHasKey('privacy', $summary);

            $details = $provider->preview('vertical.records.read', [
                'module' => $case['module'],
                'section' => $case['detail_section'],
                'limit' => 7,
            ], $context);
            $this->assertSame($case['module'], $details['module']);
            $this->assertSame($case['detail_section'], $details['section']);
            $this->assertSame(7, $details['requested_limit']);
            $this->assertLessThanOrEqual(7, count($details['records']));
            $this->assertArrayHasKey('source_may_be_truncated', $details);

            $encoded = json_encode([
                'summary' => $summary,
                'details' => $details,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            foreach ([
                'guest_email',
                'guest_phone',
                'guest_name',
                'player_name',
                'unit_price',
                'nightly_rate_snapshot',
                'payment_method',
                'ledger_entry_id',
            ] as $sensitiveField) {
                $this->assertStringNotContainsString($sensitiveField, $encoded);
            }

            $after = [
                'branches' => DB::table('branches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
                'audit_events' => DB::table('audit_events')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
                'actions' => DB::table('ai_action_runs')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
            ];

            $this->assertSame($before, $after, 'Operational read tools must not write business, audit or action records.');
        }
    }

    public function test_hospitality_resource_reads_expose_only_the_selectors_required_by_supported_actions(): void
    {
        [$owner, , $workspace, $branch, $context] = $this->createBusinessContext('hotel');
        $hospitality = app(HospitalityService::class);

        $roomTypeId = $hospitality->createRoomType(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'name' => 'اتاق مدل‌محور',
                'capacity' => 3,
            ],
        );
        $roomId = $hospitality->createRoom(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'room_type_id' => $roomTypeId,
                'room_number' => 'AI-101',
                'floor' => '1',
            ],
        );
        $rateId = $hospitality->createRate(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'room_type_id' => $roomTypeId,
                'name' => 'تعرفه مدل‌محور',
                'nightly_rate' => '125.0000',
                'valid_from' => now()->toDateString(),
                'valid_until' => now()->addDays(30)->toDateString(),
                'minimum_nights' => 1,
                'max_occupancy' => 3,
            ],
        );
        $taskId = $hospitality->createHousekeepingTask(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'room_id' => $roomId,
                'task_type' => 'cleaning',
                'priority' => 'normal',
                'title' => 'نظافت اتاق مدل‌محور',
                'idempotency_key' => 'hotel-ai-read-housekeeping-0001',
            ],
        );

        $provider = app(VerticalOperationsReadToolProvider::class);
        $roomTypes = $provider->preview('vertical.records.read', [
            'module' => 'hospitality',
            'section' => 'room_types',
            'limit' => 10,
        ], $context)['records'];
        $rooms = $provider->preview('vertical.records.read', [
            'module' => 'hospitality',
            'section' => 'rooms',
            'limit' => 10,
        ], $context)['records'];
        $rates = $provider->preview('vertical.records.read', [
            'module' => 'hospitality',
            'section' => 'rates',
            'limit' => 10,
        ], $context)['records'];
        $tasks = $provider->preview('vertical.records.read', [
            'module' => 'hospitality',
            'section' => 'housekeeping',
            'limit' => 10,
        ], $context)['records'];

        $type = collect($roomTypes)->firstWhere('selector_id', $roomTypeId);
        $room = collect($rooms)->firstWhere('selector_id', $roomId);
        $rate = collect($rates)->firstWhere('selector_id', $rateId);
        $task = collect($tasks)->firstWhere('selector_id', $taskId);

        $this->assertIsArray($type);
        $this->assertSame($roomTypeId, $type['room_type_id']);
        $this->assertTrue($type['is_active']);

        $this->assertIsArray($room);
        $this->assertSame($roomId, $room['room_id']);
        $this->assertSame($roomTypeId, $room['room_type_id']);
        $this->assertSame('AI-101', $room['room_number']);

        $this->assertIsArray($rate);
        $this->assertSame($rateId, $rate['rate_id']);
        $this->assertSame($roomTypeId, $rate['room_type_id']);
        $this->assertSame('تعرفه مدل‌محور', $rate['name']);

        $this->assertIsArray($task);
        $this->assertSame($taskId, $task['selector_id']);
        $this->assertSame(1, $task['revision']);

        $encoded = json_encode([
            'room_types' => $roomTypes,
            'rooms' => $rooms,
            'rates' => $rates,
            'tasks' => $tasks,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        foreach ([
            'internal_note',
            'guest_name',
            'guest_phone',
            'guest_email',
            'nightly_rate',
            'total_amount',
            'deposit_amount',
            'ledger_entry_id',
        ] as $sensitiveField) {
            $this->assertStringNotContainsString($sensitiveField, $encoded);
        }
    }

    public function test_hospitality_availability_read_returns_bounded_room_type_counts_and_authorized_rates(): void
    {
        [$owner, , $workspace, $branch, $context] = $this->createBusinessContext('hotel');
        $hospitality = app(HospitalityService::class);
        $roomTypeId = $hospitality->createRoomType(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'name' => 'اتاق ظرفیت‌سنجی',
                'capacity' => 3,
            ],
        );
        $hospitality->createRoom(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'room_type_id' => $roomTypeId,
                'room_number' => 'AV-101',
                'floor' => '1',
            ],
        );
        $hospitality->createRate(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'room_type_id' => $roomTypeId,
                'name' => 'نرخ ظرفیت‌سنجی',
                'nightly_rate' => '125.0000',
                'valid_from' => today()->toDateString(),
                'valid_until' => today()->addDays(30)->toDateString(),
                'minimum_nights' => 1,
                'max_occupancy' => 3,
            ],
        );

        $provider = app(VerticalOperationsReadToolProvider::class);
        $keys = array_column($provider->definitions($context), 'key');
        $this->assertContains('hospitality.availability.read', $keys);

        $arrival = today()->addDays(2)->toDateString();
        $departure = today()->addDays(4)->toDateString();
        $result = $provider->preview('hospitality.availability.read', [
            'arrival_date' => $arrival,
            'departure_date' => $departure,
            'guest_count' => 2,
            'room_type_id' => $roomTypeId,
        ], $context);

        $this->assertSame('hospitality', $result['module']);
        $this->assertSame($branch->name, $result['branch_name']);
        $this->assertSame($arrival, $result['arrival_date']);
        $this->assertSame($departure, $result['departure_date']);
        $this->assertSame(2, $result['nights']);
        $this->assertSame(2, $result['guest_count']);
        $this->assertSame(1, $result['available_room_count']);
        $this->assertSame(1, $result['room_types'][0]['available_rooms']);
        $this->assertSame('اتاق ظرفیت‌سنجی', $result['room_types'][0]['room_type_name']);
        $this->assertSame('نرخ ظرفیت‌سنجی', $result['room_types'][0]['rates'][0]['name']);

        $this->assertContains('hospitality.calendar.availability.read', $keys);
        $calendar = $provider->preview('hospitality.calendar.availability.read', [
            'start_date' => $arrival,
            'end_date' => $departure,
            'guest_count' => 2,
        ], $context);
        $this->assertSame('hospitality', $calendar['module']);
        $this->assertSame($branch->name, $calendar['branch_name']);
        $this->assertSame($arrival, $calendar['start_date']);
        $this->assertSame($departure, $calendar['end_date']);
        $this->assertSame([], $calendar['blocked_dates']);
        $this->assertTrue($calendar['calendar_is_snapshot']);

        if ($result['rates_include_amounts']) {
            $this->assertSame('125.0000', $result['room_types'][0]['rates'][0]['nightly_rate']);
        } else {
            $this->assertArrayNotHasKey('nightly_rate', $result['room_types'][0]['rates'][0]);
        }

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'AV-101',
            'room_id',
            'room_number',
            'selector_id',
            'guest_name',
            'guest_phone',
            'guest_email',
            'reservation_id',
            'payment_method',
            'ledger_entry_id',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
        $this->assertTrue($result['availability_is_snapshot']);
        $this->assertStringContainsString('دوباره', $result['notice']);

        try {
            $provider->preview('hospitality.availability.read', [
                'arrival_date' => $arrival,
                'departure_date' => today()->addDays(36)->toDateString(),
                'guest_count' => 2,
                'room_type_id' => $roomTypeId,
            ], $context);
            $this->fail('A stay longer than 31 nights must be rejected before the domain query.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        try {
            $provider->preview('hospitality.calendar.availability.read', [
                'start_date' => today()->addDay()->toDateString(),
                'end_date' => today()->addDays(75)->toDateString(),
                'guest_count' => 2,
            ], $context);
            $this->fail('A calendar window longer than 70 days must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_hospitality_folio_summary_exposes_status_counts_without_financial_or_guest_fields(): void
    {
        [, , , , $context] = $this->createBusinessContext('hotel');
        $provider = app(VerticalOperationsReadToolProvider::class);
        $definitions = $provider->definitions($context);
        $detailDefinition = collect($definitions)->firstWhere('key', 'vertical.records.read');

        $this->assertIsArray($detailDefinition);
        $this->assertContains(
            'folio_summary',
            $detailDefinition['parameters']['properties']['section']['enum'],
        );

        $result = $provider->preview('vertical.records.read', [
            'module' => 'hospitality',
            'section' => 'folio_summary',
            'limit' => 10,
        ], $context);

        $this->assertSame('hospitality', $result['module']);
        $this->assertSame('folio_summary', $result['section']);
        $this->assertLessThanOrEqual(10, count($result['records']));
        $this->assertSame([], $result['records']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'guest_name',
            'guest_email',
            'guest_phone',
            'folio_total',
            'folio_paid',
            'folio_subtotal',
            'folio_tax',
            'ledger_entry_id',
            'folio_id',
        ] as $sensitiveField) {
            $this->assertStringNotContainsString($sensitiveField, $encoded);
        }
    }

    public function test_detail_read_rejects_a_section_from_another_vertical_profile(): void
    {
        [, , , , $context] = $this->createBusinessContext('hotel');

        $this->expectException(AuthorizationException::class);
        app(VerticalOperationsReadToolProvider::class)->preview('vertical.records.read', [
            'module' => 'hospitality',
            'section' => 'orders',
        ], $context);
    }

    public function test_vertical_read_tool_rechecks_branch_membership_when_a_branch_is_explicitly_selected(): void
    {
        [$owner, $tenant, $workspace, $firstBranch] = $this->createBusinessContext('hotel');

        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز دستیار',
            'city' => 'کرج',
        ]);

        $member = User::factory()->create(['name' => 'کاربر شعبه‌ای']);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $secondBranch->getKey(),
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

        $provider = app(VerticalOperationsReadToolProvider::class);
        $definitions = $provider->definitions($context);
        $this->assertContains(
            'hospitality.overview.read',
            array_column($definitions, 'key'),
        );

        $accessibleSummary = $provider->preview('hospitality.overview.read', [], $context);
        $this->assertSame($secondBranch->name, $accessibleSummary['branch_name']);

        try {
            $provider->preview('hospitality.overview.read', [
                'branch_name' => $firstBranch->name,
            ], $context);
            $this->fail('An explicit branch outside the member scope must be rejected.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        try {
            $provider->preview('hospitality.availability.read', [
                'arrival_date' => today()->addDays(1)->toDateString(),
                'departure_date' => today()->addDays(2)->toDateString(),
                'guest_count' => 1,
                'branch_name' => $firstBranch->name,
            ], $context);
            $this->fail('Availability reads must reject another branch outside the member scope.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $this->expectException(AuthorizationException::class);
        $provider->preview('hospitality.calendar.availability.read', [
            'start_date' => today()->addDays(1)->toDateString(),
            'end_date' => today()->addDays(2)->toDateString(),
            'guest_count' => 1,
            'branch_name' => $firstBranch->name,
        ], $context);
    }

    public function test_gaming_station_availability_read_returns_only_compatible_free_stations(): void
    {
        [$owner, , $workspace, $branch, $context] = $this->createBusinessContext('gaming_center');
        $gaming = app(GamingCenterService::class);
        $workspaceId = (int) $workspace->getKey();
        $branchId = (int) $branch->getKey();

        $smallStationId = $gaming->createStation($workspaceId, $branchId, $owner, [
            'name' => 'ایستگاه کم‌ظرفیت',
            'device_type' => 'playstation',
            'capacity' => 2,
            'idempotency_key' => 'gaming-ai-availability-small-0001',
        ]);
        $reservedStationId = $gaming->createStation($workspaceId, $branchId, $owner, [
            'name' => 'ایستگاه رزروشده',
            'device_type' => 'playstation',
            'capacity' => 4,
            'idempotency_key' => 'gaming-ai-availability-reserved-0001',
        ]);
        $availableStationId = $gaming->createStation($workspaceId, $branchId, $owner, [
            'name' => 'ایستگاه آزاد',
            'device_type' => 'playstation',
            'capacity' => 6,
            'idempotency_key' => 'gaming-ai-availability-free-0001',
        ]);
        $wrongDeviceStationId = $gaming->createStation($workspaceId, $branchId, $owner, [
            'name' => 'ایستگاه رایانه',
            'device_type' => 'pc',
            'capacity' => 10,
            'idempotency_key' => 'gaming-ai-availability-pc-0001',
        ]);

        $startsAt = now()->addDays(2)->setTime(18, 0)->toIso8601String();
        $endsAt = now()->addDays(2)->setTime(20, 0)->toIso8601String();
        $reservationId = $gaming->createReservation($workspaceId, $branchId, $owner, [
            'guest_name' => 'هویت محرمانه بازیکن رزرو',
            'contact' => 'private-gaming-reservation-contact',
            'device_type' => 'playstation',
            'party_size' => 4,
            'duration_minutes' => 120,
            'starts_at' => $startsAt,
            'preferred_station_id' => $reservedStationId,
            'idempotency_key' => 'gaming-ai-availability-reservation-0001',
        ]);
        $gaming->confirmReservation(
            $workspaceId,
            $branchId,
            $reservationId,
            $owner,
            1,
            $reservedStationId,
            'gaming-ai-availability-confirm-0001',
        );

        $provider = app(VerticalOperationsReadToolProvider::class);
        $keys = array_column($provider->definitions($context), 'key');
        $this->assertContains('gaming.station.availability.read', $keys);

        $result = $provider->preview('gaming.station.availability.read', [
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'device_type' => 'playstation',
            'party_size' => 3,
        ], $context);

        $this->assertSame('gaming', $result['module']);
        $this->assertSame($branch->name, $result['branch_name']);
        $this->assertSame('playstation', $result['device_type']);
        $this->assertSame(3, $result['party_size']);
        $this->assertSame(1, $result['total_available_stations']);
        $this->assertSame(1, $result['returned_stations']);
        $this->assertFalse($result['truncated']);
        $this->assertCount(1, $result['stations']);
        $this->assertSame($availableStationId, $result['stations'][0]['station_id']);
        $this->assertSame('ایستگاه آزاد', $result['stations'][0]['name']);
        $this->assertSame(6, $result['stations'][0]['capacity']);
        $this->assertNotContains($smallStationId, array_column($result['stations'], 'station_id'));
        $this->assertNotContains($reservedStationId, array_column($result['stations'], 'station_id'));
        $this->assertNotContains($wrongDeviceStationId, array_column($result['stations'], 'station_id'));
        $this->assertTrue($result['availability_is_snapshot']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'هویت محرمانه بازیکن رزرو',
            'private-gaming-reservation-contact',
            'guest_name',
            'reservation_id',
            'session_id',
            'payment_method',
            'ledger_entry_id',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }

        try {
            $provider->preview('gaming.station.availability.read', [
                'starts_at' => $startsAt,
                'ends_at' => now()->addDays(3)->setTime(20, 0)->toIso8601String(),
                'device_type' => 'playstation',
                'party_size' => 3,
            ], $context);
            $this->fail('A Gaming station availability window longer than 24 hours must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_gaming_station_availability_read_rechecks_branch_membership(): void
    {
        [$owner, $tenant, $workspace, $firstBranch] = $this->createBusinessContext('gaming_center');
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز گیمینگ',
            'city' => 'کرج',
        ]);

        $member = User::factory()->create(['name' => 'کاربر شعبه‌ای گیمینگ']);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $secondBranch->getKey(),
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
            'request_id' => 'gaming-station-availability-branch-scope',
        ];
        $provider = app(VerticalOperationsReadToolProvider::class);
        $this->assertContains(
            'gaming.station.availability.read',
            array_column($provider->definitions($context), 'key'),
        );

        $this->expectException(AuthorizationException::class);
        $provider->preview('gaming.station.availability.read', [
            'starts_at' => now()->addDays(2)->setTime(18, 0)->toIso8601String(),
            'ends_at' => now()->addDays(2)->setTime(20, 0)->toIso8601String(),
            'device_type' => 'playstation',
            'party_size' => 2,
            'branch_name' => $firstBranch->name,
        ], $context);
    }

    public function test_restaurant_table_availability_read_returns_only_compatible_free_tables(): void
    {
        [$owner, , $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $restaurant = app(RestaurantService::class);
        $areaId = $restaurant->createDiningArea(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'سالن ظرفیت‌سنجی',
        );
        $smallTableId = $restaurant->createDiningTable(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            $areaId,
            'R-01',
            2,
        );
        $reservedTableId = $restaurant->createDiningTable(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            $areaId,
            'R-02',
            4,
        );
        $availableTableId = $restaurant->createDiningTable(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            $areaId,
            'R-03',
            6,
        );

        $startsAt = now()->addDays(2)->setTime(18, 0)->toIso8601String();
        $endsAt = now()->addDays(2)->setTime(20, 0)->toIso8601String();
        $reservationId = $restaurant->createReservation(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'guest_name' => 'هویت محرمانه مهمان رزرو',
                'contact' => 'private-restaurant-contact',
                'party_size' => 4,
                'area_id' => $areaId,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'idempotency_key' => 'restaurant-ai-availability-create-0001',
            ],
        );
        $restaurant->confirmReservation(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $reservationId,
            $owner,
            1,
            $reservedTableId,
            'restaurant-ai-availability-confirm-0001',
        );

        $provider = app(VerticalOperationsReadToolProvider::class);
        $keys = array_column($provider->definitions($context), 'key');
        $this->assertContains('restaurant.table.availability.read', $keys);

        $result = $provider->preview('restaurant.table.availability.read', [
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'party_size' => 3,
            'area_id' => $areaId,
        ], $context);

        $this->assertSame('restaurant', $result['module']);
        $this->assertSame($branch->name, $result['branch_name']);
        $this->assertSame(3, $result['party_size']);
        $this->assertSame(1, $result['total_available_tables']);
        $this->assertSame(1, $result['returned_tables']);
        $this->assertFalse($result['truncated']);
        $this->assertCount(1, $result['tables']);
        $this->assertSame($availableTableId, $result['tables'][0]['table_id']);
        $this->assertSame('R-03', $result['tables'][0]['table_number']);
        $this->assertSame('سالن ظرفیت‌سنجی', $result['tables'][0]['area_name']);
        $this->assertSame(6, $result['tables'][0]['capacity']);
        $this->assertNotContains($smallTableId, array_column($result['tables'], 'table_id'));
        $this->assertNotContains($reservedTableId, array_column($result['tables'], 'table_id'));
        $this->assertTrue($result['availability_is_snapshot']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'هویت محرمانه مهمان رزرو',
            'private-restaurant-contact',
            'guest_name',
            'reservation_id',
            'payment_method',
            'ledger_entry_id',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }

        try {
            $provider->preview('restaurant.table.availability.read', [
                'starts_at' => $startsAt,
                'ends_at' => now()->addDays(3)->setTime(20, 0)->toIso8601String(),
                'party_size' => 3,
            ], $context);
            $this->fail('A table availability window longer than 24 hours must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_restaurant_table_availability_read_rechecks_branch_membership(): void
    {
        [$owner, $tenant, $workspace, $firstBranch] = $this->createBusinessContext('restaurant');
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز رستوران',
            'city' => 'کرج',
        ]);

        $member = User::factory()->create(['name' => 'کاربر شعبه‌ای رستوران']);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $secondBranch->getKey(),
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
            'request_id' => 'restaurant-table-availability-branch-scope',
        ];
        $provider = app(VerticalOperationsReadToolProvider::class);
        $this->assertContains(
            'restaurant.table.availability.read',
            array_column($provider->definitions($context), 'key'),
        );

        $this->expectException(AuthorizationException::class);
        $provider->preview('restaurant.table.availability.read', [
            'starts_at' => now()->addDays(2)->setTime(18, 0)->toIso8601String(),
            'ends_at' => now()->addDays(2)->setTime(20, 0)->toIso8601String(),
            'party_size' => 2,
            'branch_name' => $firstBranch->name,
        ], $context);
    }

    public function test_restaurant_menu_and_floor_reference_sections_are_available_as_bounded_reads(): void
    {
        [$owner, , $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $restaurant = app(RestaurantService::class);
        $categoryId = $restaurant->createMenuCategory(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'دسته تست کاتالوگ',
        );
        $itemId = $restaurant->createMenuItem(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'category_id' => $categoryId,
                'name' => 'آیتم تست کاتالوگ',
                'price' => '10.0000',
            ],
        );
        $groupId = $restaurant->createModifierGroup(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'گروه تست',
            0,
            2,
        );
        $modifierId = $restaurant->createModifier(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            $groupId,
            'افزودنی تست',
            '2.0000',
        );
        $areaId = $restaurant->createDiningArea(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'سالن تست',
        );
        $tableId = $restaurant->createDiningTable(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            $areaId,
            'T-01',
            4,
        );

        $provider = app(VerticalOperationsReadToolProvider::class);
        $definitions = $provider->definitions($context);
        $detailDefinition = collect($definitions)->firstWhere('key', 'vertical.records.read');

        $this->assertIsArray($detailDefinition);
        $allowedSections = $detailDefinition['parameters']['properties']['section']['enum'];

        $expectedSelectors = [
            'menu' => ['item_id' => $itemId, 'category_id' => $categoryId],
            'menu_categories' => ['category_id' => $categoryId],
            'modifier_groups' => ['group_id' => $groupId],
            'modifiers' => ['modifier_id' => $modifierId, 'group_id' => $groupId],
            'areas' => ['area_id' => $areaId],
            'tables' => ['table_id' => $tableId, 'area_id' => $areaId],
        ];

        foreach ($expectedSelectors as $section => $expected) {
            $this->assertContains($section, $allowedSections);

            $result = $provider->preview('vertical.records.read', [
                'module' => 'restaurant',
                'section' => $section,
                'limit' => 5,
            ], $context);

            $this->assertSame('restaurant', $result['module']);
            $this->assertSame($section, $result['section']);
            $this->assertSame(5, $result['requested_limit']);
            $this->assertCount(1, $result['records']);

            foreach ($expected as $field => $id) {
                $this->assertSame($id, $result['records'][0][$field]);
            }
        }
    }

    public function test_reservation_and_waitlist_reads_filter_guest_identity_for_restaurant_and_gaming(): void
    {
        $cases = [
            [
                'business_type' => 'restaurant',
                'module' => 'restaurant',
                'waitlist_section' => 'waitlist',
                'reservation_section' => 'reservations',
                'create' => function (User $owner, Workspace $workspace, Branch $branch): array {
                    $service = app(RestaurantService::class);
                    $waitlistId = $service->createWaitlistEntry((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
                        'guest_name' => 'Guest Identity Must Stay Private',
                        'contact' => 'private-restaurant-contact',
                        'party_size' => 3,
                        'idempotency_key' => 'restaurant-ai-read-waitlist-0001',
                    ]);
                    $reservationId = $service->createReservation((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
                        'guest_name' => 'Reservation Identity Must Stay Private',
                        'contact' => 'private-restaurant-reservation',
                        'party_size' => 2,
                        'starts_at' => now()->addDays(2)->setTime(18, 0)->toIso8601String(),
                        'ends_at' => now()->addDays(2)->setTime(19, 30)->toIso8601String(),
                        'idempotency_key' => 'restaurant-ai-read-reservation-0001',
                    ]);

                    return ['waitlist_id' => $waitlistId, 'reservation_id' => $reservationId];
                },
            ],
            [
                'business_type' => 'gaming_center',
                'module' => 'gaming',
                'waitlist_section' => 'waitlist',
                'reservation_section' => 'reservations',
                'create' => function (User $owner, Workspace $workspace, Branch $branch): array {
                    $service = app(GamingCenterService::class);
                    $waitlistId = $service->createWaitlistEntry((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
                        'guest_name' => 'Player Identity Must Stay Private',
                        'contact' => 'private-gaming-contact',
                        'device_type' => 'playstation',
                        'party_size' => 2,
                        'idempotency_key' => 'gaming-ai-read-waitlist-0001',
                    ]);
                    $reservationId = $service->createReservation((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
                        'guest_name' => 'Gaming Reservation Identity Private',
                        'contact' => 'private-gaming-reservation',
                        'device_type' => 'playstation',
                        'party_size' => 2,
                        'duration_minutes' => 90,
                        'starts_at' => now()->addDays(2)->setTime(18, 0)->toIso8601String(),
                        'idempotency_key' => 'gaming-ai-read-reservation-0001',
                    ]);

                    return ['waitlist_id' => $waitlistId, 'reservation_id' => $reservationId];
                },
            ],
        ];

        $provider = app(VerticalOperationsReadToolProvider::class);

        foreach ($cases as $case) {
            [$owner, , $workspace, $branch, $context] = $this->createBusinessContext($case['business_type']);
            $created = $case['create']($owner, $workspace, $branch);

            foreach ([$case['waitlist_section'], $case['reservation_section']] as $section) {
                $result = $provider->preview('vertical.records.read', [
                    'module' => $case['module'],
                    'section' => $section,
                    'limit' => 10,
                ], $context);

                $this->assertSame($case['module'], $result['module']);
                $this->assertSame($section, $result['section']);
                $this->assertCount(1, $result['records']);

                if ($section === 'reservations') {
                    $this->assertSame(2, $result['records'][0]['party_size']);
                    $this->assertNotSame('', $result['records'][0]['starts_at']);
                    $this->assertArrayHasKey('status', $result['records'][0]);
                    $this->assertSame($created['reservation_id'], $result['records'][0]['reservation_id']);
                } else {
                    $this->assertSame($case['module'] === 'restaurant' ? 3 : 2, $result['records'][0]['party_size']);
                    $this->assertSame($created['waitlist_id'], $result['records'][0]['entry_id']);
                }

                $encoded = json_encode($result['records'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                foreach (['guest_name', 'contact', 'Guest Identity Must Stay Private', 'private-', 'Player Identity Must Stay Private'] as $sensitiveValue) {
                    $this->assertStringNotContainsString($sensitiveValue, $encoded);
                }
            }
        }
    }

    public function test_hospitality_reports_read_returns_branch_scoped_operational_counts_without_guest_or_financial_data(): void
    {
        [$owner, , $workspace, $branch, $context] = $this->createBusinessContext('hotel');
        $workspaceId = (int) $workspace->getKey();
        $branchId = (int) $branch->getKey();
        $service = app(HospitalityService::class);

        $roomTypeId = $service->createRoomType($workspaceId, $branchId, $owner, [
            'name' => 'نوع اتاق گزارش',
            'capacity' => 2,
        ]);
        $reservationRoomId = $service->createRoom($workspaceId, $branchId, $owner, [
            'room_type_id' => $roomTypeId,
            'room_number' => 'REPORT-101',
            'floor' => '1',
        ]);
        $housekeepingRoomId = $service->createRoom($workspaceId, $branchId, $owner, [
            'room_type_id' => $roomTypeId,
            'room_number' => 'REPORT-102',
            'floor' => '1',
            'internal_note' => 'یادداشت داخلی محرمانه اتاق',
        ]);
        $rateId = $service->createRate($workspaceId, $branchId, $owner, [
            'room_type_id' => $roomTypeId,
            'name' => 'تعرفه گزارش',
            'nightly_rate' => '125.0000',
            'valid_from' => today()->toDateString(),
            'valid_until' => today()->addDays(30)->toDateString(),
            'minimum_nights' => 1,
            'max_occupancy' => 2,
        ]);
        $service->createReservation($workspaceId, $branchId, $owner, [
            'room_id' => $reservationRoomId,
            'rate_id' => $rateId,
            'guest_name' => 'هویت محرمانه مهمان گزارش هتل',
            'guest_email' => 'private-hotel-report@example.test',
            'guest_phone' => '+989120000000',
            'guest_count' => 2,
            'arrival_date' => today()->addDays(2)->toDateString(),
            'departure_date' => today()->addDays(4)->toDateString(),
            'idempotency_key' => 'hospitality-ai-report-reservation-0001',
        ]);
        $service->createHousekeepingTask($workspaceId, $branchId, $owner, [
            'room_id' => $housekeepingRoomId,
            'task_type' => 'cleaning',
            'priority' => 'normal',
            'title' => 'عنوان خصوصی وظیفه خانه‌داری',
            'description' => 'توضیحات داخلی محرمانه',
            'idempotency_key' => 'hospitality-ai-report-housekeeping-0001',
        ]);

        $provider = app(VerticalOperationsReadToolProvider::class);
        $keys = array_column($provider->definitions($context), 'key');
        $this->assertContains('hospitality.reports.read', $keys);

        $from = today()->toDateString();
        $to = today()->addDays(7)->toDateString();
        $result = $provider->preview('hospitality.reports.read', [
            'from' => $from,
            'to' => $to,
        ], $context);

        $this->assertSame('hospitality', $result['module']);
        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame($branch->name, $result['branch_name']);
        $this->assertSame($from, $result['from']);
        $this->assertSame($to, $result['to']);
        $this->assertSame(2, $result['summary']['rooms_total']);
        $this->assertSame(1, $result['summary']['scheduled_arrivals_total']);
        $this->assertSame(1, $result['summary']['housekeeping_tasks_total']);
        $this->assertSame(1, collect($result['reservations_by_status'])->sum('total'));
        $this->assertSame(1, collect($result['housekeeping_tasks_by_status'])->sum('total'));

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'هویت محرمانه مهمان گزارش هتل',
            'private-hotel-report@example.test',
            '+989120000000',
            'REPORT-101',
            'REPORT-102',
            'یادداشت داخلی محرمانه اتاق',
            'عنوان خصوصی وظیفه خانه‌داری',
            'توضیحات داخلی محرمانه',
            'nightly_rate',
            'deposit_amount',
            'total_amount',
            'reservation_id',
            'room_id',
            'guest_email',
            'guest_phone',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }

        try {
            $provider->preview('hospitality.reports.read', [
                'from' => $from,
                'to' => today()->addDays(95)->toDateString(),
            ], $context);
            $this->fail('A Hospitality report longer than 93 days must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_restaurant_reports_read_returns_branch_scoped_operational_counts_without_guest_or_order_details(): void
    {
        [$owner, , $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $workspaceId = (int) $workspace->getKey();
        $branchId = (int) $branch->getKey();
        $service = app(RestaurantService::class);

        $categoryId = $service->createMenuCategory($workspaceId, $branchId, $owner, 'دسته گزارش');
        $menuItemId = $service->createMenuItem($workspaceId, $branchId, $owner, [
            'category_id' => $categoryId,
            'name' => 'آیتم خصوصی گزارش',
            'price' => '125000',
        ]);
        $service->createOrder($workspaceId, $branchId, $owner, [
            'channel' => 'takeaway',
            'table_id' => null,
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 2,
                'notes' => 'یادداشت محرمانه ریز سفارش',
            ]],
            'idempotency_key' => 'restaurant-ai-report-order-0001',
        ]);

        $areaId = $service->createDiningArea($workspaceId, $branchId, $owner, 'سالن گزارش');
        $service->createDiningTable($workspaceId, $branchId, $owner, $areaId, 'REPORT-T-01', 4);
        $startsAt = now()->addDays(2)->setTime(18, 0)->toIso8601String();
        $endsAt = now()->addDays(2)->setTime(19, 30)->toIso8601String();
        $service->createReservation($workspaceId, $branchId, $owner, [
            'guest_name' => 'هویت محرمانه مهمان گزارش رستوران',
            'contact' => 'private-restaurant-report-contact',
            'party_size' => 3,
            'area_id' => $areaId,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'idempotency_key' => 'restaurant-ai-report-reservation-0001',
        ]);
        $service->createWaitlistEntry($workspaceId, $branchId, $owner, [
            'guest_name' => 'هویت خصوصی صف انتظار گزارش',
            'contact' => 'private-restaurant-waitlist-contact',
            'party_size' => 2,
            'area_id' => $areaId,
            'idempotency_key' => 'restaurant-ai-report-waitlist-0001',
        ]);

        $provider = app(VerticalOperationsReadToolProvider::class);
        $keys = array_column($provider->definitions($context), 'key');
        $this->assertContains('restaurant.reports.read', $keys);

        $from = today()->toDateString();
        $to = today()->addDays(7)->toDateString();
        $result = $provider->preview('restaurant.reports.read', [
            'from' => $from,
            'to' => $to,
        ], $context);

        $this->assertSame('restaurant', $result['module']);
        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame($branch->name, $result['branch_name']);
        $this->assertSame($from, $result['from']);
        $this->assertSame($to, $result['to']);
        $this->assertSame(1, $result['summary']['orders_total']);
        $this->assertSame(1, $result['summary']['reservations_total']);
        $this->assertSame(1, $result['summary']['waitlist_entries_total']);
        $this->assertSame(1, $result['summary']['current_tables_total']);
        $this->assertSame(1, collect($result['orders_by_status'])->sum('total'));
        $this->assertSame(1, collect($result['orders_by_channel'])->sum('total'));
        $this->assertSame(1, collect($result['reservations_by_status'])->sum('total'));
        $this->assertSame(1, collect($result['waitlist_entries_by_status'])->sum('total'));

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'هویت محرمانه مهمان گزارش رستوران',
            'private-restaurant-report-contact',
            'هویت خصوصی صف انتظار گزارش',
            'private-restaurant-waitlist-contact',
            'آیتم خصوصی گزارش',
            'یادداشت محرمانه ریز سفارش',
            'guest_name',
            'reservation_id',
            'order_id',
            'menu_item_id',
            'total_amount',
            'bill_amount',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }

        try {
            $provider->preview('restaurant.reports.read', [
                'from' => $from,
                'to' => today()->addDays(95)->toDateString(),
            ], $context);
            $this->fail('A Restaurant report longer than 93 days must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_store_price_list_read_is_branch_scoped_and_hides_unit_prices_without_finance_permission(): void
    {
        [$owner, $tenant, $workspace, $allowedBranch, $ownerContext] = $this->createBusinessContext('retail');

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $productId = app(SharedOperationsService::class)->storeProduct(
            (int) $workspace->getKey(),
            $owner,
            [
                'idempotency_key' => 'ai-price-list-product-0001',
                'name' => 'کالای فهرست قیمت',
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
            ],
        );

        $storeCatalog = app(StoreCatalogExtensionService::class);
        $allowedListId = $storeCatalog->createPriceList((int) $workspace->getKey(), $owner, [
            'name' => 'فهرست شعبه مجاز',
            'currency' => $currency,
            'branch_id' => (int) $allowedBranch->getKey(),
            'idempotency_key' => 'ai-price-list-allowed-0001',
        ]);
        $globalListId = $storeCatalog->createPriceList((int) $workspace->getKey(), $owner, [
            'name' => 'فهرست عمومی فروشگاه',
            'currency' => $currency,
            'idempotency_key' => 'ai-price-list-global-0001',
        ]);
        $deniedBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترس قیمت',
            'status' => 'active',
        ]);
        $deniedListId = $storeCatalog->createPriceList((int) $workspace->getKey(), $owner, [
            'name' => 'فهرست محرمانه شعبه دیگر',
            'currency' => $currency,
            'branch_id' => (int) $deniedBranch->getKey(),
            'idempotency_key' => 'ai-price-list-denied-0001',
        ]);

        foreach ([$allowedListId, $globalListId, $deniedListId] as $listId) {
            $storeCatalog->setPriceListItem(
                (int) $workspace->getKey(),
                $listId,
                $productId,
                $owner,
                '1250.5000',
            );
        }

        $provider = app(VerticalOperationsReadToolProvider::class);
        $ownerKeys = array_column($provider->definitions($ownerContext), 'key');
        $this->assertContains('store.price_lists.read', $ownerKeys);

        $ownerResult = $provider->preview('store.price_lists.read', [], $ownerContext);
        $this->assertSame(3, $ownerResult['total']);
        $this->assertFalse($ownerResult['truncated']);
        $this->assertTrue($ownerResult['financials_visible']);
        $ownerAllowedList = collect($ownerResult['lists'])->firstWhere('name', 'فهرست شعبه مجاز');
        $this->assertNotNull($ownerAllowedList);
        $this->assertSame(0, Decimal::compare('1250.5000', $ownerAllowedList['items'][0]['unit_price']));

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'store-price-list-reader-'.$reader->getKey(),
            'name' => 'مشاهده‌گر فهرست قیمت شعبه',
            'permissions' => ['operations.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'store-price-list-reader-'.$reader->getKey(),
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $allowedBranch->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $readerContext = [
            ...$ownerContext,
            'user' => $reader,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
        ];
        $readerKeys = array_column($provider->definitions($readerContext), 'key');
        $this->assertContains('store.price_lists.read', $readerKeys);

        $readerResult = $provider->preview('store.price_lists.read', [], $readerContext);
        $this->assertSame(2, $readerResult['total']);
        $this->assertFalse($readerResult['truncated']);
        $this->assertFalse($readerResult['financials_visible']);
        $names = array_column($readerResult['lists'], 'name');
        $this->assertContains('فهرست شعبه مجاز', $names);
        $this->assertContains('فهرست عمومی فروشگاه', $names);
        $this->assertNotContains('فهرست محرمانه شعبه دیگر', $names);
        $this->assertArrayNotHasKey('unit_price', $readerResult['lists'][0]['items'][0]);

        $encoded = json_encode($readerResult, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'tenant_id',
            'workspace_id',
            'branch_id',
            'price_list_id',
            'product_id',
            'unit_price',
            '1250.5000',
        ] as $privateField) {
            $this->assertStringNotContainsString($privateField, $encoded);
        }

        $reportsOnlyUser = User::factory()->create();
        $tenant->users()->attach($reportsOnlyUser->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'store-price-list-reports-only-'.$reportsOnlyUser->getKey(),
            'name' => 'فقط مشاهده گزارش فروشگاه',
            'permissions' => ['reports.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reportsOnlyUser->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'store-price-list-reports-only-'.$reportsOnlyUser->getKey(),
            'status' => 'active',
        ]);
        $reportsOnlyContext = [
            ...$ownerContext,
            'user' => $reportsOnlyUser,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
        ];
        $reportsOnlyKeys = array_column($provider->definitions($reportsOnlyContext), 'key');
        $this->assertContains('store.reports.read', $reportsOnlyKeys);
        $this->assertNotContains('store.price_lists.read', $reportsOnlyKeys);

        try {
            $provider->preview('store.price_lists.read', [], $reportsOnlyContext);
            $this->fail('A reports.view-only user without operations.view or branch access must not read price lists.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        try {
            $provider->preview('store.price_lists.read', ['branch_id' => (int) $allowedBranch->getKey()], $ownerContext);
            $this->fail('The fixed price-list read must not accept caller-controlled selectors or filters.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_store_stock_reservation_summary_is_bounded_and_count_only(): void
    {
        [, , $workspace, , $ownerContext] = $this->createBusinessContext('retail');

        $provider = app(VerticalOperationsReadToolProvider::class);
        $ownerKeys = array_column($provider->definitions($ownerContext), 'key');
        $this->assertContains('store.stock.reservations.summary.read', $ownerKeys);

        $summary = $provider->preview('store.stock.reservations.summary.read', [], $ownerContext);

        $this->assertSame(0, $summary['total']);
        $this->assertFalse($summary['truncated']);
        $this->assertSame([], $summary['branches']);

        try {
            $provider->preview('store.stock.reservations.summary.read', ['branch_id' => 1], $ownerContext);
            $this->fail('The fixed Store reservation summary must reject caller-controlled filters.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $encoded = json_encode($summary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'tenant_id',
            'workspace_id',
            'branch_id',
            'warehouse_id',
            'product_id',
            'sale_order_id',
            'reservation_id',
            'quantity',
            'unit_price',
            'customer',
        ] as $privateField) {
            $this->assertStringNotContainsString($privateField, $encoded);
        }
    }

    public function test_store_report_read_returns_bounded_metrics_and_financial_totals_only_for_authorized_roles(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('retail');
        $provider = app(VerticalOperationsReadToolProvider::class);

        $keys = array_column($provider->definitions($context), 'key');
        $this->assertContains('store.reports.read', $keys);

        $from = today()->subDays(30)->toDateString();
        $to = today()->toDateString();
        $result = $provider->preview('store.reports.read', [
            'from' => $from,
            'to' => $to,
        ], $context);

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame($from, $result['from']);
        $this->assertSame($to, $result['to']);
        $this->assertCount(4, $result['metrics']);
        $this->assertLessThanOrEqual(31, count($result['daily_sales_trend']));
        $this->assertLessThanOrEqual(8, count($result['top_selling_products']));
        $this->assertIsArray($result['financial_totals']);
        $this->assertNotSame('', $result['financial_note']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'tenant_id',
            'workspace_id',
            'branch_id',
            'customer_id',
            'party_id',
            'order_id',
            'payment_id',
            'created_by',
            'phone',
            'email',
            'address',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }

        try {
            $provider->preview('store.reports.read', [
                'from' => today()->subDays(93)->toDateString(),
                'to' => $to,
            ], $context);
            $this->fail('A Store report longer than 93 days must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_store_report_read_is_not_exposed_without_active_tenant_and_workspace_membership(): void
    {
        [, , , , $context] = $this->createBusinessContext('retail');
        $outsider = User::factory()->create();
        $outsiderContext = [
            ...$context,
            'user' => $outsider,
        ];
        $provider = app(VerticalOperationsReadToolProvider::class);
        $keys = array_column($provider->definitions($outsiderContext), 'key');
        $this->assertNotContains('store.reports.read', $keys);

        $this->expectException(AuthorizationException::class);
        $provider->preview('store.reports.read', [], $outsiderContext);
    }

    public function test_hospitality_and_restaurant_reports_are_not_exposed_without_reports_permission(): void
    {
        foreach (['hotel', 'restaurant'] as $businessType) {
            [, $tenant, $workspace, $branch] = $this->createBusinessContext($businessType);
            $member = User::factory()->create(['name' => 'عضو بدون مجوز گزارش']);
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

            $memberContext = [
                'user' => $member,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
                'request_id' => 'operational-report-denied-'.$businessType,
            ];
            $keys = array_column(app(VerticalOperationsReadToolProvider::class)->definitions($memberContext), 'key');
            $reportKey = $businessType === 'hotel' ? 'hospitality.reports.read' : 'restaurant.reports.read';
            $this->assertNotContains($reportKey, $keys);

            try {
                if ($businessType === 'hotel') {
                    app(HospitalityService::class)->reportData(
                        (int) $workspace->getKey(),
                        (int) $branch->getKey(),
                        $member,
                        today()->toDateString(),
                        today()->toDateString(),
                    );
                } else {
                    app(RestaurantService::class)->reportData(
                        (int) $workspace->getKey(),
                        (int) $branch->getKey(),
                        $member,
                        today()->toDateString(),
                        today()->toDateString(),
                    );
                }

                $this->fail('A member without reports.view must be denied by the domain service itself.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: array<string, mixed>} */

    public function test_vertical_read_tools_are_hidden_for_disabled_accounts_and_suspended_tenant_memberships(): void
    {
        [$owner, $tenant, $workspace, , $context] = $this->createBusinessContext('hotel');
        $provider = app(VerticalOperationsReadToolProvider::class);

        $staleOwner = User::query()->findOrFail($owner->getKey());
        $disabledContext = [...$context, 'user' => $staleOwner];
        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertSame([], $provider->definitions($disabledContext));

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => null]);
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->assertSame([], $provider->definitions($context));
    }



    public function test_vertical_read_tool_provider_rejects_stale_disabled_user_and_inactive_workspace_membership(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext('restaurant');
        $provider = app(VerticalOperationsReadToolProvider::class);
        $staleOwner = User::query()->findOrFail($owner->getKey());
        $context['user'] = $staleOwner;

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertSame([], $provider->definitions($context));

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => null]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->assertSame([], $provider->definitions($context));

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'active']);
        DB::table('workspaces')
            ->where('id', $workspace->getKey())
            ->where('tenant_id', $tenant->getKey())
            ->update(['archived_at' => now()]);

        $this->assertSame([], $provider->definitions($context));
    }


    private function createBusinessContext(string $businessType): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ابزار '.$businessType],
            [
                'name' => 'سازمان ابزار '.$businessType,
                'business_type' => $businessType,
            ],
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
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
                'request_id' => 'vertical-read-'.$businessType,
            ],
        ];
    }
}
