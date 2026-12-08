<?php

namespace Tests\Feature\Restaurant;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestaurantReservationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_reservation_creation_confirmation_and_status_changes_are_idempotent_and_revision_guarded(): void
    {
        Carbon::setTestNow('2026-12-06 12:00:00');
        $fixture = $this->restaurantFixture('رستوران رزرو و تعارض میز');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        $areaId = $fixture['areaId'];
        $tableId = $fixture['tableId'];
        $parameters = $fixture['parameters'];
        $session = $fixture['session'];

        $firstPayload = [
            'guest_name' => 'مهمان نخست',
            'contact' => '09120000000',
            'party_size' => 3,
            'area_id' => $areaId,
            'starts_at' => '2026-12-07 19:00:00',
            'ends_at' => '2026-12-07 20:00:00',
            'source' => 'phone',
            'idempotency_key' => 'restaurant-reservation-first-001',
        ];

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.restaurant.reservations.store', $parameters), $firstPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $first = DB::table('restaurant_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('idempotency_key', $firstPayload['idempotency_key'])
            ->firstOrFail();

        $this->assertSame('pending', $first->status);
        $this->assertSame(1, (int) $first->revision);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.reservation.created',
            'subject_type' => 'restaurant_reservation',
            'subject_id' => $first->id,
        ]);
        $reservationAuditMetadata = json_decode((string) DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'restaurant.reservation.created')
            ->where('subject_id', $first->id)
            ->value('metadata'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame((int) $branch->id, $reservationAuditMetadata['branch_id']);

        // A replay of the exact request returns the same reservation and event.
        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.restaurant.reservations.store', $parameters), $firstPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('restaurant_reservations', 1);
        $this->assertDatabaseCount('restaurant_reservation_events', 1);

        $changedPayload = [...$firstPayload, 'guest_name' => 'نام متفاوت'];
        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.restaurant.reservations.store', $parameters), $changedPayload)
            ->assertSessionHasErrors('idempotency_key');

        $secondPayload = [
            ...$firstPayload,
            'guest_name' => 'مهمان دوم',
            'contact' => '09121111111',
            'idempotency_key' => 'restaurant-reservation-second-001',
        ];

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.restaurant.reservations.store', $parameters), $secondPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $second = DB::table('restaurant_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('idempotency_key', $secondPayload['idempotency_key'])
            ->firstOrFail();

        // Confirmation locks the table, checks capacity and area, and records the assignment.
        $confirmFirst = [
            'expected_revision' => 1,
            'table_id' => $tableId,
            'idempotency_key' => 'restaurant-confirm-first-001',
        ];
        $confirmUrl = route('workspaces.restaurant.reservations.confirm', [
            ...$parameters,
            $first->id,
        ]);

        $this->actingAs($owner)
            ->withSession($session)
            ->post($confirmUrl, $confirmFirst)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $first->id,
            'status' => 'confirmed',
            'table_id' => $tableId,
            'revision' => 2,
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $tableId,
            'status' => 'reserved',
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.reservation.confirmed',
            'subject_type' => 'restaurant_reservation',
            'subject_id' => $first->id,
        ]);

        // Exact confirmation replay must not append another reservation event.
        $this->actingAs($owner)
            ->withSession($session)
            ->post($confirmUrl, $confirmFirst)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            2,
            DB::table('restaurant_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('reservation_id', $first->id)
                ->count(),
        );

        // Simulate a stale available flag: the overlap query must still prevent
        // a second active reservation from taking the same table and time range.
        DB::table('restaurant_dining_tables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('id', $tableId)
            ->update(['status' => 'available']);

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.restaurant.reservations.confirm', [
                ...$parameters,
                $second->id,
            ]), [
                'expected_revision' => 1,
                'table_id' => $tableId,
                'idempotency_key' => 'restaurant-confirm-second-001',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('table_id');

        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $second->id,
            'status' => 'pending',
            'table_id' => null,
            'revision' => 1,
        ]);

        // Cancellation requires a reason and releases a still-reserved table.
        $cancelUrl = route('workspaces.restaurant.reservations.status', [
            ...$parameters,
            $first->id,
        ]);
        $this->actingAs($owner)
            ->withSession($session)
            ->patch($cancelUrl, [
                'expected_revision' => 2,
                'next_status' => 'cancelled',
                'idempotency_key' => 'restaurant-cancel-first-001',
            ])
            ->assertSessionHasErrors('reason');

        $this->actingAs($owner)
            ->withSession($session)
            ->patch($cancelUrl, [
                'expected_revision' => 2,
                'next_status' => 'cancelled',
                'reason' => 'مهمان درخواست لغو داد',
                'idempotency_key' => 'restaurant-cancel-first-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $first->id,
            'status' => 'cancelled',
            'revision' => 3,
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.reservation.status_changed',
            'subject_type' => 'restaurant_reservation',
            'subject_id' => $first->id,
        ]);

        // The second reservation can now acquire the released table.
        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.restaurant.reservations.confirm', [
                ...$parameters,
                $second->id,
            ]), [
                'expected_revision' => 1,
                'table_id' => $tableId,
                'idempotency_key' => 'restaurant-confirm-second-002',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // No-show is rejected until the reservation end time has passed.
        $noShowUrl = route('workspaces.restaurant.reservations.status', [
            ...$parameters,
            $second->id,
        ]);
        $noShowPayload = [
            'expected_revision' => 2,
            'next_status' => 'no_show',
            'reason' => 'مهمان مراجعه نکرد',
            'idempotency_key' => 'restaurant-no-show-second-001',
        ];

        $this->actingAs($owner)
            ->withSession($session)
            ->patch($noShowUrl, $noShowPayload)
            ->assertSessionHasErrors('reservation');

        Carbon::setTestNow('2026-12-07 21:00:00');

        $this->actingAs($owner)
            ->withSession($session)
            ->patch($noShowUrl, $noShowPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $second->id,
            'status' => 'no_show',
            'revision' => 3,
        ]);
        $this->assertDatabaseHas('restaurant_reservation_events', [
            'reservation_id' => $first->id,
            'from_status' => 'confirmed',
            'to_status' => 'cancelled',
            'reason' => 'مهمان درخواست لغو داد',
        ]);
        $this->assertDatabaseHas('restaurant_reservation_events', [
            'reservation_id' => $second->id,
            'from_status' => 'confirmed',
            'to_status' => 'no_show',
            'reason' => 'مهمان مراجعه نکرد',
        ]);
    }

    public function test_waitlist_creation_and_state_transitions_are_idempotent_audited_and_revision_guarded(): void
    {
        $fixture = $this->restaurantFixture('رستوران صف انتظار');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        $areaId = $fixture['areaId'];
        $parameters = $fixture['parameters'];
        $session = $fixture['session'];

        $payload = [
            'guest_name' => 'مهمان صف',
            'contact' => '09123333333',
            'party_size' => 4,
            'area_id' => $areaId,
            'idempotency_key' => 'restaurant-waitlist-create-001',
        ];

        $url = route('workspaces.restaurant.waitlist.store', $parameters);
        $this->actingAs($owner)
            ->withSession($session)
            ->post($url, $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $entry = DB::table('restaurant_waitlist_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('idempotency_key', $payload['idempotency_key'])
            ->firstOrFail();

        $this->actingAs($owner)
            ->withSession($session)
            ->post($url, $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('restaurant_waitlist_entries', 1);
        $this->assertDatabaseCount('restaurant_waitlist_events', 1);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.waitlist.created',
            'subject_type' => 'restaurant_waitlist_entry',
            'subject_id' => $entry->id,
        ]);

        $this->actingAs($owner)
            ->withSession($session)
            ->post($url, [...$payload, 'guest_name' => 'نام متفاوت'])
            ->assertSessionHasErrors('idempotency_key');

        $readyUrl = route('workspaces.restaurant.waitlist.status', [
            ...$parameters,
            $entry->id,
        ]);
        $readyPayload = [
            'expected_revision' => 1,
            'next_status' => 'ready',
            'idempotency_key' => 'restaurant-waitlist-ready-001',
        ];

        $this->actingAs($owner)
            ->withSession($session)
            ->patch($readyUrl, $readyPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->withSession($session)
            ->patch($readyUrl, $readyPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('restaurant_waitlist_entries', [
            'id' => $entry->id,
            'status' => 'ready',
            'revision' => 2,
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.waitlist.status_changed',
            'subject_type' => 'restaurant_waitlist_entry',
            'subject_id' => $entry->id,
        ]);
        $this->assertSame(
            2,
            DB::table('restaurant_waitlist_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('entry_id', $entry->id)
                ->count(),
        );

        $cancelUrl = route('workspaces.restaurant.waitlist.status', [
            ...$parameters,
            $entry->id,
        ]);
        $this->actingAs($owner)
            ->withSession($session)
            ->patch($cancelUrl, [
                'expected_revision' => 2,
                'next_status' => 'cancelled',
                'idempotency_key' => 'restaurant-waitlist-cancel-001',
            ])
            ->assertSessionHasErrors('reason');

        $this->actingAs($owner)
            ->withSession($session)
            ->patch($cancelUrl, [
                'expected_revision' => 2,
                'next_status' => 'cancelled',
                'reason' => 'مهمان صف را ترک کرد',
                'idempotency_key' => 'restaurant-waitlist-cancel-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('restaurant_waitlist_entries', [
            'id' => $entry->id,
            'status' => 'cancelled',
            'revision' => 3,
        ]);
        $this->assertDatabaseHas('restaurant_waitlist_events', [
            'entry_id' => $entry->id,
            'from_status' => 'ready',
            'to_status' => 'cancelled',
            'reason' => 'مهمان صف را ترک کرد',
        ]);

        $this->actingAs($owner)
            ->withSession($session)
            ->patch($cancelUrl, [
                'expected_revision' => 2,
                'next_status' => 'cancelled',
                'reason' => 'مهمان صف را ترک کرد',
                'idempotency_key' => 'restaurant-waitlist-stale-001',
            ])
            ->assertStatus(409);
    }

    public function test_branch_scoped_restaurant_member_cannot_read_or_write_reservations_in_another_branch(): void
    {
        $fixture = $this->restaurantFixture('رستوران جداسازی شعب');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        $session = $fixture['session'];

        app(CurrentTenant::class)->set($tenant);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترس',
            'code' => 'RESTAURANT-OTHER',
            'is_main' => false,
            'status' => 'active',
        ]);
        $otherParameters = [$workspace->getKey(), $otherBranch->getKey()];

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $member->getKey(),
            'branch_manager',
        );

        $this->actingAs($member)
            ->withSession($session)
            ->get(route('workspaces.restaurant.reservations.page', $fixture['parameters']))
            ->assertOk();

        $this->actingAs($member)
            ->withSession($session)
            ->get(route('workspaces.restaurant.reservations.page', $otherParameters))
            ->assertForbidden();

        $this->actingAs($member)
            ->withSession($session)
            ->post(route('workspaces.restaurant.reservations.store', $otherParameters), [
                'guest_name' => 'رزرو غیرمجاز',
                'party_size' => 2,
                'starts_at' => '2026-12-08 19:00:00',
                'ends_at' => '2026-12-08 20:00:00',
                'idempotency_key' => 'restaurant-branch-denied-001',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('restaurant_reservations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $otherBranch->getKey(),
        ]);
    }

    /**
     * @return array{
     *     owner: User,
     *     tenant: mixed,
     *     workspace: mixed,
     *     branch: mixed,
     *     areaId: int,
     *     tableId: int,
     *     parameters: array<int, int>,
     *     session: array<string, int>
     * }
     */
    private function restaurantFixture(string $name): array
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
            ['name' => $name],
            [
                'name' => $name.' سازمان',
                'business_type' => 'restaurant',
            ],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی '.$name,
            'code' => 'RESTAURANT-MAIN',
            'is_main' => true,
            'status' => 'active',
        ]);
        $parameters = [$workspace->getKey(), $branch->getKey()];
        $session = ['current_tenant_id' => $tenant->getKey()];

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.restaurant.dining-areas.store', $parameters), [
                'name' => 'سالن اصلی',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $areaId = (int) DB::table('restaurant_dining_areas')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->value('id');

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.restaurant.dining-tables.store', $parameters), [
                'area_id' => $areaId,
                'table_number' => 'T-01',
                'capacity' => 4,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $tableId = (int) DB::table('restaurant_dining_tables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('table_number', 'T-01')
            ->value('id');

        return [
            'owner' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'branch' => $branch,
            'areaId' => $areaId,
            'tableId' => $tableId,
            'parameters' => $parameters,
            'session' => $session,
        ];
    }
}
