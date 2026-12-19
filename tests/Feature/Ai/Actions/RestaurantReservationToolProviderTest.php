<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\RestaurantReservationToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Restaurant\RestaurantService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class RestaurantReservationToolProviderTest extends TestCase
{
    use RefreshDatabase;

    private CurrentTenant $tenantContext;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantContext = new CurrentTenant;
        $this->workspaceContext = new CurrentWorkspace;

        app()->instance(CurrentTenant::class, $this->tenantContext);
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_restaurant_reservation_read_is_private_and_writes_require_approval_and_are_idempotent(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00', 'UTC'));

        [$owner, $tenant, $workspace, $branch, $areaId, $tableId, $context] = $this->restaurantContext();
        $restaurant = app(RestaurantService::class);

        $smallTableId = $restaurant->createDiningTable(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            $areaId,
            'T-02-small',
            2,
        );

        $startsAt = Carbon::parse('2026-12-18 11:00:00', 'UTC');
        $endsAt = Carbon::parse('2026-12-18 12:00:00', 'UTC');
        $reservationId = $restaurant->createReservation(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'guest_name' => 'PRIVATE-GUEST-NAME-MUST-NOT-LEAK',
                'contact' => 'PRIVATE-GUEST-CONTACT-MUST-NOT-LEAK',
                'party_size' => 3,
                'area_id' => $areaId,
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
                'source' => 'phone',
                'idempotency_key' => 'restaurant-ai-reservation-create-001',
            ],
        );

        $provider = app(RestaurantReservationToolProvider::class);
        $definitions = $provider->definitions($context);
        $this->assertSame(
            [
                'restaurant.reservations.read',
                'restaurant.reservation.confirm',
                'restaurant.reservation.arrive',
            ],
            array_column($definitions, 'key'),
        );

        $available = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('restaurant.reservations.read', $available);
        $this->assertContains('restaurant.reservation.confirm', $available);
        $this->assertContains('restaurant.reservation.arrive', $available);

        $read = app(ToolRegistry::class)->preview('restaurant.reservations.read', [], $context);
        $reservation = collect($read['reservations'])->firstWhere('selector_id', $reservationId);
        $table = collect($read['tables'])->firstWhere('selector_id', $tableId);

        $this->assertNotNull($reservation);
        $this->assertSame(1, $reservation['revision']);
        $this->assertSame('pending', $reservation['status']);
        $this->assertNotNull($table);
        $this->assertSame(4, $table['capacity']);
        $this->assertSame('available', $table['status']);
        $this->assertArrayNotHasKey('guest_name', $reservation);
        $this->assertArrayNotHasKey('contact', $reservation);

        $encodedRead = json_encode($read, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('PRIVATE-GUEST-NAME-MUST-NOT-LEAK', $encodedRead);
        $this->assertStringNotContainsString('PRIVATE-GUEST-CONTACT-MUST-NOT-LEAK', $encodedRead);

        $lifecycle = app(ActionLifecycleService::class);
        $actionsBeforePreview = DB::table('ai_action_runs')->count();

        try {
            $lifecycle->createPreview('restaurant.reservation.confirm', [
                'reservation_id' => $reservationId,
                'expected_revision' => 1,
                'table_id' => $smallTableId,
            ], 'restaurant-ai-small-table-confirm-001', $context);

            $this->fail('A table smaller than the party must not be previewed for confirmation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('table_id', $exception->errors());
        }

        $this->assertSame($actionsBeforePreview, DB::table('ai_action_runs')->count());

        $confirmation = $lifecycle->createPreview('restaurant.reservation.confirm', [
            'reservation_id' => $reservationId,
            'expected_revision' => $reservation['revision'],
            'table_id' => $tableId,
        ], 'restaurant-ai-confirm-action-0001', $context);

        $this->assertSame('pending_approval', $confirmation->status);
        $this->assertStringContainsString('T-01', $confirmation->preview['summary']);
        $this->assertStringNotContainsString('PRIVATE-GUEST-NAME-MUST-NOT-LEAK', $confirmation->preview['summary']);
        $this->assertStringNotContainsString('PRIVATE-GUEST-CONTACT-MUST-NOT-LEAK', json_encode($confirmation->preview, JSON_THROW_ON_ERROR));

        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $reservationId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'status' => 'pending',
            'table_id' => null,
            'revision' => 1,
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $tableId,
            'status' => 'available',
            'revision' => 1,
        ]);

        $lifecycle->approve((string) $confirmation->public_id, (string) $confirmation->snapshot_hash, $context);
        $completedConfirmation = $lifecycle->execute(
            (string) $confirmation->public_id,
            (string) $confirmation->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedConfirmation->status);
        $this->assertSame($reservationId, (int) $completedConfirmation->result['record_id']);
        $this->assertSame('confirmed', $completedConfirmation->result['status']);
        $this->assertArrayNotHasKey('guest_name', $completedConfirmation->result);
        $this->assertArrayNotHasKey('contact', $completedConfirmation->result);

        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $reservationId,
            'status' => 'confirmed',
            'table_id' => $tableId,
            'revision' => 2,
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $tableId,
            'status' => 'reserved',
            'revision' => 2,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.reservation.confirmed',
            'subject_id' => $reservationId,
        ]);

        $reservationEventsAfterConfirmation = DB::table('restaurant_reservation_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('reservation_id', $reservationId)
            ->count();
        $this->assertSame(2, $reservationEventsAfterConfirmation);

        $replayedConfirmation = $lifecycle->execute(
            (string) $confirmation->public_id,
            (string) $confirmation->snapshot_hash,
            $context,
        );
        $this->assertSame('completed', $replayedConfirmation->status);
        $this->assertSame(
            $reservationEventsAfterConfirmation,
            DB::table('restaurant_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('reservation_id', $reservationId)
                ->count(),
        );

        try {
            $lifecycle->createPreview('restaurant.reservation.arrive', [
                'reservation_id' => $reservationId,
                'expected_revision' => 2,
            ], 'restaurant-ai-arrival-early-001', $context);

            $this->fail('Arrival must not be previewed before the reservation window starts.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reservation_id', $exception->errors());
        }

        Carbon::setTestNow(Carbon::parse('2026-12-18 11:01:00', 'UTC'));

        $freshRead = app(ToolRegistry::class)->preview('restaurant.reservations.read', [], $context);
        $freshReservation = collect($freshRead['reservations'])->firstWhere('selector_id', $reservationId);
        $this->assertSame(2, $freshReservation['revision']);
        $this->assertSame('confirmed', $freshReservation['status']);

        $arrival = $lifecycle->createPreview('restaurant.reservation.arrive', [
            'reservation_id' => $reservationId,
            'expected_revision' => $freshReservation['revision'],
        ], 'restaurant-ai-arrival-action-0001', $context);

        $this->assertSame('pending_approval', $arrival->status);
        $this->assertStringNotContainsString('PRIVATE-GUEST-NAME-MUST-NOT-LEAK', $arrival->preview['summary']);
        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $reservationId,
            'status' => 'confirmed',
            'revision' => 2,
        ]);

        $lifecycle->approve((string) $arrival->public_id, (string) $arrival->snapshot_hash, $context);
        $completedArrival = $lifecycle->execute(
            (string) $arrival->public_id,
            (string) $arrival->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedArrival->status);
        $this->assertSame('arrived', $completedArrival->result['status']);
        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $reservationId,
            'status' => 'arrived',
            'table_id' => $tableId,
            'revision' => 3,
        ]);

        $reservationEventsAfterArrival = DB::table('restaurant_reservation_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('reservation_id', $reservationId)
            ->count();
        $this->assertSame(3, $reservationEventsAfterArrival);

        $replayedArrival = $lifecycle->execute(
            (string) $arrival->public_id,
            (string) $arrival->snapshot_hash,
            $context,
        );
        $this->assertSame('completed', $replayedArrival->status);
        $this->assertSame(
            $reservationEventsAfterArrival,
            DB::table('restaurant_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('reservation_id', $reservationId)
                ->count(),
        );
    }

    public function test_restaurant_read_only_member_sees_read_tool_but_not_reservation_writes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00', 'UTC'));

        [, $tenant, $workspace, , , , $context] = $this->restaurantContext();
        $member = User::factory()->create(['name' => 'عضو فقط خواندنی']);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $memberContext = [
            ...$context,
            'user' => $member,
            'request_id' => 'restaurant-read-only-member-request',
        ];

        $definitions = app(RestaurantReservationToolProvider::class)->definitions($memberContext);
        $keys = array_column($definitions, 'key');

        $this->assertContains('restaurant.reservations.read', $keys);
        $this->assertNotContains('restaurant.reservation.confirm', $keys);
        $this->assertNotContains('restaurant.reservation.arrive', $keys);

        $available = array_column(app(ToolRegistry::class)->availableTo($memberContext), 'key');
        $this->assertContains('restaurant.reservations.read', $available);
        $this->assertNotContains('restaurant.reservation.confirm', $available);
        $this->assertNotContains('restaurant.reservation.arrive', $available);

        $this->expectException(AuthorizationException::class);
        app(ActionLifecycleService::class)->createPreview('restaurant.reservation.confirm', [
            'reservation_id' => 1,
            'expected_revision' => 1,
            'table_id' => 1,
        ], 'restaurant-read-only-confirm-001', $memberContext);
    }

    /**
     * @return array{
     *     0: User,
     *     1: Tenant,
     *     2: Workspace,
     *     3: Branch,
     *     4: int,
     *     5: int,
     *     6: array<string, mixed>
     * }
     */
    private function restaurantContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);
        $this->tenantContext->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری تست رزرو دستیار'],
            [
                'name' => 'سازمان تست رزرو دستیار',
                'business_type' => 'restaurant',
            ],
        );
        $this->workspaceContext->set($workspace);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی تست دستیار',
            'city' => 'تهران',
        ]);

        $restaurant = app(RestaurantService::class);
        $areaId = $restaurant->createDiningArea(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'سالن اصلی دستیار',
        );
        $tableId = $restaurant->createDiningTable(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            $areaId,
            'T-01',
            4,
        );

        return [
            $owner,
            $tenant,
            $workspace,
            $branch,
            $areaId,
            $tableId,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'restaurant-assistant-test-request',
                'conversation_scope' => 'workspace',
            ],
        ];
    }
}
