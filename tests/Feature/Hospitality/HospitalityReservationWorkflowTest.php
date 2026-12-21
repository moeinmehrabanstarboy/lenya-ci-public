<?php

namespace Tests\Feature\Hospitality;

use App\Models\Plan;
use App\Models\User;
use App\Notifications\HospitalityCheckoutDueNotification;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HospitalityReservationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_reservation_wizard_page_only_exposes_booking_specific_props(): void
    {
        $fixture = $this->hospitalityFixture('هتل آزمون داده محدود رزرو');
        $owner = $fixture['owner'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        $session = $fixture['session'];
        $base = $fixture['base'];

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('workspaces.hospitality.reservations.create', $base))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('verticals/hospitality/reservations/create')
                ->where('workspace.id', $workspace->getKey())
                ->where('branch.id', $branch->getKey())
                ->where('canManage', true)
                ->where('canSettle', true)
                ->where('canViewFinance', true)
                ->has('financialAccounts')
                ->missing('reservations')
                ->missing('stays')
                ->missing('tasks')
                ->missing('rooms')
                ->missing('roomTypes')
                ->missing('rates')
                ->missing('incomeCategories'));
    }

    public function test_calendar_availability_marks_fully_booked_nights_but_not_checkout_day(): void
    {
        $fixture = $this->hospitalityFixture('هتل آزمون تقویم ظرفیت');
        $owner = $fixture['owner'];
        $rooms = $fixture['rooms'];
        $rateId = $fixture['rateId'];
        $session = $fixture['session'];
        $base = $fixture['base'];

        foreach (['101', '102'] as $index => $roomNumber) {
            $this->actingAs($owner)
                ->withSession($session)
                ->post(route('workspaces.hospitality.reservations.store', $base), [
                    'arrival_date' => '2026-12-05',
                    'departure_date' => '2026-12-07',
                    'guest_count' => 2,
                    'room_id' => $rooms[$roomNumber]->id,
                    'rate_id' => $rateId,
                    'guest_name' => 'مهمان تقویم '.$index,
                    'tax_rate' => '0.0000',
                    'deposit_amount' => '0.0000',
                    'idempotency_key' => 'hotel-calendar-reservation-'.$index.'-0001',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('workspaces.hospitality.availability.calendar', [
                ...$base,
                'start_date' => '2026-12-03',
                'end_date' => '2026-12-08',
                'guest_count' => 2,
            ]))
            ->assertOk()
            ->assertJsonPath('blockedDates', ['2026-12-05', '2026-12-06']);
    }

    public function test_room_availability_and_reservation_date_updates_enforce_half_open_overlap_and_revision_idempotency(): void
    {
        $fixture = $this->hospitalityFixture('هتل آزمون هم‌پوشانی');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        $rooms = $fixture['rooms'];
        $rateId = $fixture['rateId'];
        $session = $fixture['session'];
        $base = $fixture['base'];

        $createReservation = function (
            string $roomNumber,
            string $arrival,
            string $departure,
            string $key,
            string $guestName,
        ) use ($owner, $tenant, $workspace, $rooms, $rateId, $session, $base): object {
            $this->actingAs($owner)
                ->withSession($session)
                ->post(route('workspaces.hospitality.reservations.store', $base), [
                    'arrival_date' => $arrival,
                    'departure_date' => $departure,
                    'guest_count' => 2,
                    'room_id' => $rooms[$roomNumber]->id,
                    'rate_id' => $rateId,
                    'guest_name' => $guestName,
                    'tax_rate' => '0.0000',
                    'deposit_amount' => '0.0000',
                    'idempotency_key' => $key,
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $reservation = DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $base[1])
                ->where('idempotency_key', $key)
                ->firstOrFail();

            $this->assertHospitalityAuditBranch(
                $tenant->getKey(),
                $workspace->getKey(),
                (int) $base[1],
                'hospitality.reservation.created',
                (int) $reservation->id,
            );

            return $reservation;
        };

        // Half-open ranges permit a new stay to begin exactly when the previous one ends.
        $first = $createReservation(
            '101',
            '2026-12-05',
            '2026-12-07',
            'hotel-adjacent-first-0001',
            'مهمان نخست',
        );
        $second = $createReservation(
            '101',
            '2026-12-07',
            '2026-12-08',
            'hotel-adjacent-second-0001',
            'مهمان دوم',
        );

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('workspaces.hospitality.availability', [
                ...$base,
                'arrival_date' => '2026-12-07',
                'departure_date' => '2026-12-08',
                'guest_count' => 2,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'rooms')
            ->assertJsonPath('rooms.0.roomNumber', '102');

        $dateUrl = route('workspaces.hospitality.reservations.dates', [
            ...$base,
            $first->id,
        ]);

        // Extending the first stay into the next confirmed reservation is rejected atomically.
        $this->actingAs($owner)
            ->withSession($session)
            ->patch($dateUrl, [
                'expected_revision' => 1,
                'arrival_date' => '2026-12-05',
                'departure_date' => '2026-12-08',
                'idempotency_key' => 'hotel-overlap-date-change-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('departure_date');

        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $first->id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'arrival_date' => '2026-12-05',
            'departure_date' => '2026-12-07',
            'revision' => 1,
        ]);
        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $second->id,
            'status' => 'confirmed',
            'arrival_date' => '2026-12-07',
            'departure_date' => '2026-12-08',
        ]);

        $validUpdate = [
            'expected_revision' => 1,
            'arrival_date' => '2026-12-04',
            'departure_date' => '2026-12-07',
            'idempotency_key' => 'hotel-valid-date-change-0001',
        ];

        $this->actingAs($owner)
            ->withSession($session)
            ->patch($dateUrl, $validUpdate)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $first->id,
            'arrival_date' => '2026-12-04',
            'departure_date' => '2026-12-07',
            'revision' => 2,
        ]);

        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.reservation.dates_updated',
            $first->id,
        );

        // Replaying the same key and payload must not create another history event or revision.
        $this->actingAs($owner)
            ->withSession($session)
            ->patch($dateUrl, $validUpdate)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $first->id,
            'revision' => 2,
            'arrival_date' => '2026-12-04',
            'departure_date' => '2026-12-07',
        ]);
        $this->assertSame(
            2,
            DB::table('hospitality_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('reservation_id', $first->id)
                ->count(),
        );

        // A separate request based on the old revision receives a conflict.
        $this->actingAs($owner)
            ->withSession($session)
            ->patch($dateUrl, [
                'expected_revision' => 1,
                'arrival_date' => '2026-12-04',
                'departure_date' => '2026-12-06',
                'idempotency_key' => 'hotel-stale-date-change-0001',
            ])
            ->assertStatus(409);

        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $first->id,
            'revision' => 2,
            'arrival_date' => '2026-12-04',
            'departure_date' => '2026-12-07',
        ]);
    }

    public function test_future_reservations_can_use_occupied_rooms_without_allowing_early_check_in_or_overlapping_extensions(): void
    {
        $fixture = $this->hospitalityFixture('هتل آزمون رزرو آتی اتاق اشغال');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        $rooms = $fixture['rooms'];
        $rateId = $fixture['rateId'];
        $session = $fixture['session'];
        $base = $fixture['base'];

        Carbon::setTestNow('2026-12-05 13:00:00');

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.reservations.store', $base), [
                'arrival_date' => '2026-12-05',
                'departure_date' => '2026-12-07',
                'guest_count' => 2,
                'room_id' => $rooms['101']->id,
                'rate_id' => $rateId,
                'guest_name' => 'مهمان اول',
                'tax_rate' => '0.0000',
                'deposit_amount' => '0.0000',
                'idempotency_key' => 'hotel-occupied-first-reservation-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $firstReservation = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('idempotency_key', 'hotel-occupied-first-reservation-001')
            ->firstOrFail();

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.reservations.check-in', [
                ...$base,
                $firstReservation->id,
            ]), [
                'expected_revision' => 1,
                'idempotency_key' => 'hotel-occupied-first-checkin-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hospitality_rooms', [
            'id' => $rooms['101']->id,
            'operational_status' => 'occupied',
        ]);

        // The current room state must not hide a date range that starts after the active booking.
        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('workspaces.hospitality.availability', [
                ...$base,
                'arrival_date' => '2026-12-07',
                'departure_date' => '2026-12-08',
                'guest_count' => 2,
            ]))
            ->assertOk()
            ->assertJsonPath('rooms.0.roomNumber', '101');

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.reservations.store', $base), [
                'arrival_date' => '2026-12-07',
                'departure_date' => '2026-12-08',
                'guest_count' => 2,
                'room_id' => $rooms['101']->id,
                'rate_id' => $rateId,
                'guest_name' => 'مهمان دوم',
                'tax_rate' => '0.0000',
                'deposit_amount' => '0.0000',
                'idempotency_key' => 'hotel-occupied-second-reservation-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $secondReservation = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('idempotency_key', 'hotel-occupied-second-reservation-001')
            ->firstOrFail();

        $this->assertSame('confirmed', $secondReservation->status);

        // A booked future stay prevents the current guest's extension from overlapping it.
        $this->actingAs($owner)
            ->withSession($session)
            ->patch(route('workspaces.hospitality.reservations.dates', [
                ...$base,
                $firstReservation->id,
            ]), [
                'expected_revision' => 2,
                'arrival_date' => '2026-12-05',
                'departure_date' => '2026-12-08',
                'idempotency_key' => 'hotel-occupied-block-extension-001',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('departure_date');

        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $firstReservation->id,
            'departure_date' => '2026-12-07',
            'revision' => 2,
        ]);

        // On the next arrival date, check-in still waits for the room to be physically ready.
        Carbon::setTestNow('2026-12-07 13:00:00');

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.reservations.check-in', [
                ...$base,
                $secondReservation->id,
            ]), [
                'expected_revision' => 1,
                'idempotency_key' => 'hotel-occupied-second-checkin-001',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('room');

        $this->assertDatabaseMissing('hospitality_stays', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'reservation_id' => $secondReservation->id,
        ]);
        $this->assertDatabaseHas('hospitality_rooms', [
            'id' => $rooms['101']->id,
            'operational_status' => 'occupied',
        ]);
    }

    public function test_extending_a_checked_in_stay_updates_open_and_recognized_folios_without_rewriting_payments(): void
    {
        $fixture = $this->hospitalityFixture('هتل آزمون تمدید اقامت');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        $rooms = $fixture['rooms'];
        $rateId = $fixture['rateId'];
        $session = $fixture['session'];
        $base = $fixture['base'];
        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');
        app(CurrentTenant::class)->set($tenant);
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق اقامتگاه آزمون تمدید',
            'type' => 'cash',
            'currency' => $currency,
        ]);

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.reservations.store', $base), [
                'arrival_date' => '2026-12-05',
                'departure_date' => '2026-12-07',
                'guest_count' => 2,
                'room_id' => $rooms['101']->id,
                'rate_id' => $rateId,
                'guest_name' => 'مهمان تمدید اقامت',
                'tax_rate' => '0.0000',
                'deposit_amount' => '0.0000',
                'idempotency_key' => 'hotel-extension-reservation-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $reservation = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('idempotency_key', 'hotel-extension-reservation-0001')
            ->firstOrFail();

        Carbon::setTestNow('2026-12-05 13:00:00');

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.reservations.check-in', [
                ...$base,
                $reservation->id,
            ]), [
                'expected_revision' => 1,
                'idempotency_key' => 'hotel-extension-checkin-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $stay = DB::table('hospitality_stays')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('reservation_id', $reservation->id)
            ->firstOrFail();
        $folio = DB::table('hospitality_folios')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('stay_id', $stay->id)
            ->firstOrFail();

        $this->assertSame('open', $folio->status);
        $this->assertSame('200.0000', Decimal::add('0.0000', (string) $folio->total_amount));

        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.stay.checked_in',
            (int) $stay->id,
        );

        $this->actingAs($owner)
            ->withSession($session)
            ->patch(route('workspaces.hospitality.reservations.dates', [
                ...$base,
                $reservation->id,
            ]), [
                'expected_revision' => 2,
                'arrival_date' => '2026-12-05',
                'departure_date' => '2026-12-08',
                'idempotency_key' => 'hotel-extension-dates-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $reservation->id,
            'status' => 'checked_in',
            'arrival_date' => '2026-12-05',
            'departure_date' => '2026-12-08',
            'revision' => 3,
            'total_amount' => '300.0000',
        ]);
        $this->assertDatabaseHas('hospitality_folio_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'folio_id' => $folio->id,
            'kind' => 'accommodation',
            'quantity' => '3.0000',
            'unit_amount' => '100.0000',
            'total_amount' => '300.0000',
        ]);
        $this->assertDatabaseHas('hospitality_folios', [
            'id' => $folio->id,
            'status' => 'open',
            'total_amount' => '300.0000',
            'revision' => 2,
        ]);

        // A partial payment recognizes the existing folio before the guest requests a second extension.
        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.folios.settlement', [
                ...$base,
                $folio->id,
            ]), [
                'financial_account_id' => $cashAccount->getKey(),
                'amount' => '100.0000',
                'idempotency_key' => 'hotel-extension-first-payment-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $folio = DB::table('hospitality_folios')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('stay_id', $stay->id)
            ->firstOrFail();

        $this->assertSame('partial', $folio->status);
        $this->assertDecimalSame('100.0000', $folio->paid_amount);
        $this->assertNotNull($folio->recognized_at);

        $this->actingAs($owner)
            ->withSession($session)
            ->patch(route('workspaces.hospitality.reservations.dates', [
                ...$base,
                $reservation->id,
            ]), [
                'expected_revision' => 3,
                'arrival_date' => '2026-12-05',
                'departure_date' => '2026-12-09',
                'reason' => 'تمدید دوم پس از پرداخت بخشی از فاکتور',
                'idempotency_key' => 'hotel-extension-after-payment-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $reservation->id,
            'status' => 'checked_in',
            'arrival_date' => '2026-12-05',
            'departure_date' => '2026-12-09',
            'revision' => 4,
            'total_amount' => '400.0000',
        ]);

        $folio = DB::table('hospitality_folios')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('stay_id', $stay->id)
            ->firstOrFail();

        $this->assertDatabaseHas('hospitality_folios', [
            'id' => $folio->id,
            'status' => 'partial',
            'subtotal_amount' => '400.0000',
            'tax_amount' => '0.0000',
            'total_amount' => '400.0000',
            'paid_amount' => '100.0000',
            'revision' => 5,
        ]);

        $this->assertDatabaseHas('hospitality_stay_extensions', [
            'stay_id' => $stay->id,
            'previous_departure_date' => '2026-12-08',
            'new_departure_date' => '2026-12-09',
            'extension_amount' => '100.0000',
            'created_by' => $owner->getKey(),
        ]);

        $receivableChartId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', '1100')
            ->value('id');
        $revenueChartId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', '4000')
            ->value('id');

        $incrementLedgerEntryId = (int) DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('type', 'journal')
            ->orderByDesc('id')
            ->value('id');

        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $incrementLedgerEntryId,
            'chart_account_id' => $receivableChartId,
            'side' => 'debit',
            'amount' => '100.0000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $incrementLedgerEntryId,
            'chart_account_id' => $revenueChartId,
            'side' => 'credit',
            'amount' => '100.0000',
        ]);

        $this->assertSame(
            2,
            DB::table('hospitality_stay_extensions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('stay_id', $stay->id)
                ->count(),
        );
    }

    public function test_branch_scoped_member_cannot_read_or_write_another_hospitality_branch(): void
    {
        $fixture = $this->hospitalityFixture('هتل آزمون جداسازی شعبه');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        $session = $fixture['session'];
        $base = $fixture['base'];

        app(CurrentTenant::class)->set($tenant);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترس',
            'code' => 'HOTEL-OTHER',
            'is_main' => false,
            'status' => 'active',
        ]);
        $otherBase = [$workspace->getKey(), $otherBranch->getKey()];

        $branchMember = User::factory()->create();
        $tenant->users()->attach($branchMember->getKey(), ['role' => 'member']);
        $workspace->users()->attach($branchMember->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $branchMember->getKey(),
            'branch_manager',
        );

        $room = $fixture['rooms']->get('101');
        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.reservations.store', $base), [
                'arrival_date' => '2026-12-03',
                'departure_date' => '2026-12-04',
                'guest_count' => 2,
                'room_id' => $room->id,
                'rate_id' => $fixture['rateId'],
                'guest_name' => 'مهمان آزمون محرمانگی مالی',
                'tax_rate' => '10.0000',
                'deposit_amount' => '0.0000',
                'idempotency_key' => 'hospitality-finance-visibility-reservation-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $reservation = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('guest_name', 'مهمان آزمون محرمانگی مالی')
            ->firstOrFail();

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.reservations.check-in', [
                ...$base,
                $reservation->id,
            ]), [
                'expected_revision' => (int) $reservation->revision,
                'idempotency_key' => 'hospitality-finance-visibility-checkin-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($branchMember)
            ->withSession($session)
            ->get(route('workspaces.hospitality.show', $base))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('canViewFinance', false)
                ->has('reservations', 1)
                ->where('reservations.0.total_amount', null)
                ->where('reservations.0.deposit_amount', null)
                ->where('reservations.0.deposit_refundable_amount', null)
                ->has('stays', 1)
                ->where('stays.0.status', 'active')
                ->where('stays.0.folio_total', null)
                ->where('stays.0.folio_paid', null)
                ->where('stays.0.folio_remaining', null)
                ->where('stays.0.folioItems', [])
                ->where('stays.0.folioPayments', []));

        $this->actingAs($branchMember)
            ->withSession($session)
            ->get(route('workspaces.hospitality.show', $otherBase))
            ->assertForbidden();

        $this->actingAs($branchMember)
            ->withSession($session)
            ->post(route('workspaces.hospitality.room-types.store', $otherBase), [
                'code' => 'HIDDEN',
                'name' => 'نوع اتاق غیرمجاز',
                'capacity' => 2,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('hospitality_room_types', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'HIDDEN',
        ]);
    }

    /**
     * @return array{
     *     owner: User,
     *     tenant: mixed,
     *     workspace: mixed,
     *     branch: mixed,
     *     rooms: Collection,
     *     rateId: int,
     *     session: array<string, int>,
     *     base: array<int, int>
     * }
     */
    public function test_housekeeping_tasks_enforce_branch_assignment_revision_lifecycle_and_idempotency(): void
    {
        $fixture = $this->hospitalityFixture('هتل آزمون گردش خانه‌داری');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        app(CurrentTenant::class)->set($tenant);
        $room = $fixture['rooms']->get('101');
        $session = $fixture['session'];
        $base = $fixture['base'];

        $worker = User::factory()->create();
        $tenant->users()->attach($worker->getKey(), ['role' => 'member']);
        $workspace->users()->attach($worker->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $worker->getKey(),
            'branch_manager',
        );

        $taskPayload = [
            'room_id' => (int) $room->id,
            'task_type' => 'cleaning',
            'priority' => 'high',
            'title' => 'نظافت اتاق ۱۰۱',
            'description' => 'آماده‌سازی اتاق پس از خروج مهمان',
            'idempotency_key' => 'hotel-housekeeping-create-0001',
        ];
        $storeUrl = route('workspaces.hospitality.housekeeping.store', $base);

        $this->actingAs($owner)
            ->withSession($session)
            ->post($storeUrl, $taskPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $task = DB::table('hospitality_housekeeping_tasks')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('idempotency_key', $taskPayload['idempotency_key'])
            ->firstOrFail();

        $this->assertSame('pending', $task->status);
        $this->assertSame(1, (int) $task->revision);
        $this->assertDatabaseHas('hospitality_rooms', [
            'id' => $room->id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'operational_status' => 'cleaning',
        ]);
        $this->assertDatabaseHas('hospitality_housekeeping_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'task_id' => $task->id,
            'from_status' => null,
            'to_status' => 'pending',
            'idempotency_key' => hash('sha256', 'hospitality.task.created:'.$taskPayload['idempotency_key']),
        ]);
        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.housekeeping.created',
            (int) $task->id,
        );

        // Retrying creation with the same key and payload must not create another task.
        $this->actingAs($owner)
            ->withSession($session)
            ->post($storeUrl, $taskPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('hospitality_housekeeping_tasks', 1);
        $this->assertDatabaseCount('hospitality_housekeeping_events', 1);

        $assignUrl = route('workspaces.hospitality.housekeeping.assignee', [
            ...$base,
            $task->id,
        ]);
        $outsideWorker = User::factory()->create();
        $tenant->users()->attach($outsideWorker->getKey(), ['role' => 'member']);
        $workspace->users()->attach($outsideWorker->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->withSession($session)
            ->patch($assignUrl, [
                'expected_revision' => 1,
                'assignee_user_id' => $outsideWorker->getKey(),
                'idempotency_key' => 'hotel-housekeeping-invalid-assignee-01',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('assignee_user_id');

        $this->assertDatabaseHas('hospitality_housekeeping_tasks', [
            'id' => $task->id,
            'assignee_user_id' => null,
            'revision' => 1,
        ]);

        $this->actingAs($owner)
            ->withSession($session)
            ->patch($assignUrl, [
                'expected_revision' => 1,
                'assignee_user_id' => $worker->getKey(),
                'idempotency_key' => 'hotel-housekeeping-valid-assignee-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $statusUrl = route('workspaces.hospitality.housekeeping.status', [
            ...$base,
            $task->id,
        ]);
        $transitions = [
            [
                'next_status' => 'in_progress',
                'expected_revision' => 2,
                'idempotency_key' => 'hotel-housekeeping-progress-0001',
                'reason' => '',
            ],
            [
                'next_status' => 'inspection',
                'expected_revision' => 3,
                'idempotency_key' => 'hotel-housekeeping-inspection-01',
                'reason' => 'پاک‌سازی اولیه انجام شد.',
            ],
            [
                'next_status' => 'completed',
                'expected_revision' => 4,
                'idempotency_key' => 'hotel-housekeeping-complete-001',
                'reason' => 'نتیجه بازرسی: اتاق آماده پذیرش است.',
            ],
        ];

        foreach ($transitions as $transition) {
            $this->actingAs($owner)
                ->withSession($session)
                ->patch($statusUrl, $transition)
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $this->assertDatabaseHas('hospitality_housekeeping_tasks', [
            'id' => $task->id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'assignee_user_id' => $worker->getKey(),
            'status' => 'completed',
            'revision' => 5,
            'completed_by' => $owner->getKey(),
        ]);
        $this->assertDatabaseHas('hospitality_rooms', [
            'id' => $room->id,
            'operational_status' => 'ready',
        ]);
        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.housekeeping.status_changed',
            (int) $task->id,
        );

        $events = DB::table('hospitality_housekeeping_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('task_id', $task->id)
            ->orderBy('id')
            ->get();

        $this->assertSame(
            ['pending', 'pending', 'in_progress', 'inspection', 'completed'],
            $events->pluck('to_status')->all(),
        );
        $this->assertSame(5, $events->count());
        $this->assertSame(
            3,
            DB::table('audit_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('event_key', 'hospitality.housekeeping.status_changed')
                ->where('subject_id', $task->id)
                ->count(),
        );

        // Replaying the successful final transition is safe and creates no second event.
        $this->actingAs($owner)
            ->withSession($session)
            ->patch($statusUrl, $transitions[2])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('hospitality_housekeeping_events', 5);
        $this->assertDatabaseHas('hospitality_housekeeping_tasks', [
            'id' => $task->id,
            'status' => 'completed',
            'revision' => 5,
        ]);

        // A new request based on the old revision must be rejected.
        $this->actingAs($owner)
            ->withSession($session)
            ->patch($statusUrl, [
                'expected_revision' => 4,
                'next_status' => 'completed',
                'reason' => 'تغییر با نسخه قدیمی',
                'idempotency_key' => 'hotel-housekeeping-stale-revision-01',
            ])
            ->assertStatus(409);

        $this->assertDatabaseHas('hospitality_housekeeping_tasks', [
            'id' => $task->id,
            'status' => 'completed',
            'revision' => 5,
        ]);
    }

    private function assertHospitalityAuditBranch(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        string $eventKey,
        int $subjectId,
    ): void {
        $event = DB::table('audit_events')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('event_key', $eventKey)
            ->where('subject_id', $subjectId)
            ->first();

        $this->assertNotNull($event, "Missing Hospitality Audit event {$eventKey}.");
        $metadata = json_decode((string) $event->metadata, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($branchId, (int) ($metadata['branch_id'] ?? 0));
    }

    public function test_due_stay_is_marked_for_settlement_without_automatic_checkout_or_room_release(): void
    {
        $fixture = $this->hospitalityFixture('هتل آزمون پایان زمان اقامت');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        $room = $fixture['rooms']['101'];
        $base = $fixture['base'];
        $session = $fixture['session'];

        $receptionist = User::factory()->create();
        $tenant->users()->attach($receptionist->getKey(), ['role' => 'member']);
        $workspace->users()->attach($receptionist->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);
        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $receptionist->getKey(),
            'employee',
        );

        $disabledReceptionist = User::factory()->create();
        $suspendedTenantReceptionist = User::factory()->create();
        $inactiveWorkspaceReceptionist = User::factory()->create();
        $inactiveBranchReceptionist = User::factory()->create();

        foreach ([
            $suspendedTenantReceptionist,
            $inactiveWorkspaceReceptionist,
            $inactiveBranchReceptionist,
        ] as $recipient) {
            DB::table('tenant_user')->insert([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $recipient->getKey(),
                'role' => 'member',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('workspace_user')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $recipient->getKey(),
                'role' => 'member',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('branch_memberships')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'user_id' => $recipient->getKey(),
                'role' => 'employee',
                'status' => 'active',
                'is_default' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $suspendedTenantReceptionist->getKey())
            ->update(['status' => 'suspended']);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $inactiveWorkspaceReceptionist->getKey())
            ->update(['status' => 'inactive']);
        DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('user_id', $inactiveBranchReceptionist->getKey())
            ->update(['status' => 'inactive']);

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $disabledReceptionist->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $disabledReceptionist->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $disabledReceptionist->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('users')
            ->where('id', $disabledReceptionist->getKey())
            ->update(['disabled_at' => now()]);

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.reservations.store', $base), [
                'arrival_date' => '2026-12-03',
                'departure_date' => '2026-12-04',
                'guest_count' => 1,
                'room_id' => $room->id,
                'rate_id' => $fixture['rateId'],
                'guest_name' => 'مهمان در انتظار خروج',
                'idempotency_key' => 'hotel-due-stay-reservation-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $reservation = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('idempotency_key', 'hotel-due-stay-reservation-0001')
            ->firstOrFail();

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.reservations.check-in', [
                ...$base,
                $reservation->id,
            ]), [
                'expected_revision' => 1,
                'idempotency_key' => 'hotel-due-stay-checkin-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $stay = DB::table('hospitality_stays')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('reservation_id', $reservation->id)
            ->firstOrFail();

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', $timezone));

        $this->artisan('hospitality:advance-stay-statuses --limit=250')
            ->assertExitCode(0);

        $stay = DB::table('hospitality_stays')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('id', $stay->id)
            ->firstOrFail();

        $this->assertSame('awaiting_settlement', $stay->status);
        $this->assertSame(2, (int) $stay->revision);
        $this->assertNull($stay->checked_out_at);
        $this->assertNull($stay->checked_out_by);

        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $reservation->id,
            'status' => 'checked_in',
        ]);
        $this->assertDatabaseHas('hospitality_rooms', [
            'id' => $room->id,
            'operational_status' => 'occupied',
        ]);
        $this->assertDatabaseHas('hospitality_stay_events', [
            'stay_id' => $stay->id,
            'event_key' => 'departure_due',
            'from_status' => 'active',
            'to_status' => 'awaiting_settlement',
            'actor_user_id' => null,
        ]);

        $notification = DB::table('notifications')
            ->where('type', HospitalityCheckoutDueNotification::class)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $receptionist->getKey())
            ->first();

        $this->assertNotNull($notification);
        $this->assertDatabaseMissing('notifications', [
            'type' => HospitalityCheckoutDueNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $disabledReceptionist->getKey(),
        ]);
        foreach ([
            $suspendedTenantReceptionist,
            $inactiveWorkspaceReceptionist,
            $inactiveBranchReceptionist,
        ] as $ineligibleRecipient) {
            $this->assertDatabaseMissing('notifications', [
                'type' => HospitalityCheckoutDueNotification::class,
                'notifiable_type' => User::class,
                'notifiable_id' => $ineligibleRecipient->getKey(),
            ]);
        }
        $notificationData = json_decode((string) $notification->data, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('hospitality_checkout_due', $notificationData['kind']);
        $this->assertSame((int) $stay->id, (int) $notificationData['stay_id']);
        $this->assertSame((int) $branch->getKey(), (int) $notificationData['branch_id']);
        $this->assertSame('awaiting_settlement', $notificationData['status']);
        $this->assertSame(
            '/workspaces/'.$workspace->getKey().'/branches/'.$branch->getKey().'/hospitality/folio?stay_id='.$stay->id,
            $notificationData['url'],
        );

        $this->artisan('hospitality:advance-stay-statuses --limit=250')
            ->assertExitCode(0);

        $this->assertSame(
            1,
            DB::table('hospitality_stay_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('stay_id', $stay->id)
                ->where('event_key', 'departure_due')
                ->count(),
        );
        $this->assertSame(
            1,
            DB::table('notifications')
                ->where('type', HospitalityCheckoutDueNotification::class)
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $receptionist->getKey())
                ->count(),
        );
        $this->assertSame(
            0,
            DB::table('notifications')
                ->where('type', HospitalityCheckoutDueNotification::class)
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $disabledReceptionist->getKey())
                ->count(),
        );
    }

    public function test_unaccepted_reservation_expires_after_departure_and_cannot_be_checked_in(): void
    {
        $fixture = $this->hospitalityFixture('هتل آزمون انقضای رزرو');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];
        $room = $fixture['rooms']['101'];
        $base = $fixture['base'];
        $session = $fixture['session'];
        app(CurrentTenant::class)->set($tenant);
        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق بازپرداخت رزرو منقضی',
            'type' => 'cash',
            'currency' => $currency,
        ]);

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.reservations.store', $base), [
                'arrival_date' => '2026-12-03',
                'departure_date' => '2026-12-04',
                'guest_count' => 1,
                'room_id' => $room->id,
                'rate_id' => $fixture['rateId'],
                'guest_name' => 'مهمان پذیرش‌نشده',
                'deposit_amount' => '50.0000',
                'deposit_financial_account_id' => $cashAccount->getKey(),
                'idempotency_key' => 'hotel-unaccepted-reservation-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $reservation = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('idempotency_key', 'hotel-unaccepted-reservation-0001')
            ->firstOrFail();

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-04 01:00:00', $timezone));

        $this->artisan('hospitality:advance-stay-statuses --limit=250')
            ->assertExitCode(0);

        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $reservation->id,
            'status' => 'expired',
            'revision' => 2,
        ]);
        $this->assertDatabaseHas('hospitality_reservation_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'reservation_id' => $reservation->id,
            'from_status' => 'confirmed',
            'to_status' => 'expired',
            'actor_user_id' => null,
        ]);
        $this->assertDatabaseHas('hospitality_rooms', [
            'id' => $room->id,
            'operational_status' => 'ready',
        ]);
        $this->assertDatabaseMissing('hospitality_stays', [
            'reservation_id' => $reservation->id,
        ]);

        // The expired reservation no longer occupies the room's availability window.
        $this->actingAs($owner)->withSession($session)
            ->get(route('workspaces.hospitality.availability', [
                ...$base,
                'arrival_date' => '2026-12-04',
                'departure_date' => '2026-12-05',
                'guest_count' => 1,
            ]))
            ->assertOk()
            ->assertJsonPath('rooms.0.roomNumber', '101');

        // The entire refundable deposit remains available after automatic expiry.
        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $reservation->id,
            'deposit_refundable_amount' => '50.0000',
        ]);

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.reservations.deposit-refunds', [
                ...$base,
                $reservation->id,
            ]), [
                'financial_account_id' => $cashAccount->getKey(),
                'idempotency_key' => 'hotel-expired-reservation-refund-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $reservation->id,
            'deposit_refundable_amount' => '0.0000',
            'status' => 'expired',
        ]);
        $this->assertDatabaseHas('hospitality_reservation_deposit_refunds', [
            'reservation_id' => $reservation->id,
            'amount' => '50.0000',
            'financial_account_id' => $cashAccount->getKey(),
        ]);

        // Re-running the scheduler cannot create another expiry event or revision.
        $this->artisan('hospitality:advance-stay-statuses --limit=250')
            ->assertExitCode(0);
        $this->assertSame(
            1,
            DB::table('hospitality_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('reservation_id', $reservation->id)
                ->where('to_status', 'expired')
                ->count(),
        );

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.reservations.check-in', [
                ...$base,
                $reservation->id,
            ]), [
                'expected_revision' => 2,
                'idempotency_key' => 'hotel-expired-reservation-checkin-0001',
            ])
            ->assertStatus(409);

        $this->assertDatabaseMissing('hospitality_stays', [
            'reservation_id' => $reservation->id,
        ]);
    }

    public function test_hospitality_due_stay_command_runs_every_minute(): void
    {
        $events = app(Schedule::class)->events();
        $matches = array_values(array_filter(
            $events,
            static fn ($event): bool => is_string($event->command ?? null)
                && str_contains($event->command, 'hospitality:advance-stay-statuses'),
        ));

        $this->assertCount(1, $matches);
        $this->assertSame('* * * * *', $matches[0]->expression);
    }

    public function test_room_type_codes_are_generated_sequentially_when_omitted(): void
    {
        $fixture = $this->hospitalityFixture('هتل آزمون شناسه خودکار');
        $owner = $fixture['owner'];
        $tenant = $fixture['tenant'];
        $workspace = $fixture['workspace'];
        $branch = $fixture['branch'];

        $base = [$workspace->getKey(), $branch->getKey()];
        foreach ([
            ['اتاق خانوادگی', 'RT-02'],
            ['اتاق ویژه', 'RT-03'],
        ] as [$name, $expectedCode]) {
            $this->actingAs($owner)
                ->withSession($fixture['session'])
                ->post(route('workspaces.hospitality.room-types.store', $base), [
                    'name' => $name,
                    'capacity' => 4,
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('hospitality_room_types', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => $expectedCode,
                'name' => $name,
            ]);
        }
    }

    private function hospitalityFixture(string $name): array
    {
        Carbon::setTestNow('2026-12-03 13:00:00');

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'hotel', 'currency' => 'USD'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی '.$name,
            'code' => 'HOTEL-MAIN',
            'is_main' => true,
            'status' => 'active',
        ]);
        $session = ['current_tenant_id' => $tenant->getKey()];
        $base = [$workspace->getKey(), $branch->getKey()];

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.room-types.store', $base), [
                'code' => 'STD',
                'name' => 'اتاق استاندارد',
                'capacity' => 3,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $roomTypeId = (int) DB::table('hospitality_room_types')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'اتاق استاندارد')
            ->value('id');

        foreach (['101', '102'] as $roomNumber) {
            $this->actingAs($owner)
                ->withSession($session)
                ->post(route('workspaces.hospitality.rooms.store', $base), [
                    'room_type_id' => $roomTypeId,
                    'room_number' => $roomNumber,
                    'floor' => '1',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $rooms = DB::table('hospitality_rooms')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->orderBy('room_number')
            ->get()
            ->keyBy('room_number');

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('workspaces.hospitality.rates.store', $base), [
                'room_type_id' => $roomTypeId,
                'name' => 'نرخ پایه',
                'nightly_rate' => '100.0000',
                'valid_from' => '2026-12-03',
                'valid_until' => '2026-12-20',
                'minimum_nights' => 1,
                'max_occupancy' => 3,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $rateId = (int) DB::table('hospitality_room_rates')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->value('id');

        return [
            'owner' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'branch' => $branch,
            'rooms' => $rooms,
            'rateId' => $rateId,
            'session' => $session,
            'base' => $base,
        ];
    }
}
