<?php

namespace Tests\Feature\Hospitality;

use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HospitalityBillingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_hospitality_deposits_cancellation_tax_and_partial_folio_payments_post_balanced_ledger_entries(): void
    {
        Carbon::setTestNow('2026-12-03 13:00:00');

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'هتل آزمایشی گردش مالی'],
            ['name' => 'هتل آزمایشی', 'business_type' => 'hotel', 'currency' => 'USD'],
        );

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی هتل',
            'code' => 'HOTEL-01',
            'status' => 'active',
        ]);

        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');

        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق پذیرش هتل',
            'type' => 'cash',
            'currency' => $currency,
        ]);

        $session = ['current_tenant_id' => $tenant->getKey()];
        $base = [$workspace->getKey(), $branch->getKey()];

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.room-types.store', $base), [
                'code' => 'STD',
                'name' => 'اتاق استاندارد',
                'capacity' => 3,
                'description' => 'اتاق استاندارد آزمون مالی',
                'amenities' => [],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $roomTypeId = (int) DB::table('hospitality_room_types')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'اتاق استاندارد')
            ->value('id');

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.rooms.store', $base), [
                'room_type_id' => $roomTypeId,
                'room_number' => '101',
                'floor' => '1',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.rooms.store', $base), [
                'room_type_id' => $roomTypeId,
                'room_number' => '102',
                'floor' => '1',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $rooms = DB::table('hospitality_rooms')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->orderBy('room_number')
            ->get()
            ->keyBy('room_number');

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.rates.store', $base), [
                'room_type_id' => $roomTypeId,
                'name' => 'نرخ پایه',
                'nightly_rate' => '200.0500',
                'valid_from' => '2026-12-03',
                'valid_until' => '2026-12-10',
                'minimum_nights' => 1,
                'max_occupancy' => 3,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $rateId = (int) DB::table('hospitality_room_rates')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->value('id');

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.reservations.store', $base), [
                'arrival_date' => '2026-12-03',
                'departure_date' => '2026-12-04',
                'guest_count' => 2,
                'room_id' => $rooms['101']->id,
                'rate_id' => $rateId,
                'guest_name' => 'مهمان اول',
                'tax_rate' => '10.0000',
                'deposit_amount' => '50.0000',
                'deposit_financial_account_id' => $cashAccount->getKey(),
                'idempotency_key' => 'hotel-reservation-deposit-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $reservation = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('room_id', $rooms['101']->id)
            ->firstOrFail();

        $this->assertDecimalSame('200.0500', $reservation->subtotal_amount);
        $this->assertDecimalSame('20.0100', $reservation->tax_amount);
        $this->assertDecimalSame('220.0600', $reservation->total_amount);
        $this->assertDecimalSame('50.0000', $reservation->deposit_amount);

        $cashChartId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $cashAccount->getKey())
            ->value('id');
        $advanceChartId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', '2200')
            ->value('id');

        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $reservation->deposit_ledger_entry_id,
            'chart_account_id' => $cashChartId,
            'side' => 'debit',
            'amount' => '50.0000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $reservation->deposit_ledger_entry_id,
            'chart_account_id' => $advanceChartId,
            'side' => 'credit',
            'amount' => '50.0000',
        ]);

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.reservations.check-in', [
                ...$base,
                $reservation->id,
            ]), [
                'expected_revision' => 1,
                'idempotency_key' => 'hotel-checkin-first-room-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $stay = DB::table('hospitality_stays')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('reservation_id', $reservation->id)
            ->firstOrFail();

        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.stay.checked_in',
            (int) $stay->id,
        );

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.folio-items.store', [
                ...$base,
                $stay->id,
            ]), [
                'description' => 'خدمت صبحانه',
                'quantity' => '2.0000',
                'unit_amount' => '10.0050',
                'tax_rate' => '5.0000',
                'idempotency_key' => 'hotel-breakfast-folio-item-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        Carbon::setTestNow('2026-12-04 11:00:00');

        // An unpaid stay cannot be checked out; this rejection must leave operations unchanged.
        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.stays.check-out', [
                ...$base,
                $stay->id,
            ]), [
                'expected_revision' => 1,
                'idempotency_key' => 'hotel-checkout-unpaid-first-room-0001',
            ])->assertRedirect()->assertSessionHasErrors('folio');

        $this->assertDatabaseHas('hospitality_stays', [
            'id' => $stay->id,
            'status' => 'active',
            'revision' => 1,
            'checked_out_at' => null,
        ]);
        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $reservation->id,
            'status' => 'checked_in',
        ]);
        $this->assertDatabaseHas('hospitality_rooms', [
            'id' => $rooms['101']->id,
            'operational_status' => 'occupied',
        ]);

        $folio = DB::table('hospitality_folios')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('stay_id', $stay->id)
            ->firstOrFail();

        $paymentUrl = route('workspaces.hospitality.folios.settlement', [
            ...$base,
            $folio->id,
        ]);
        $paymentPayload = [
            'financial_account_id' => $cashAccount->getKey(),
            'amount' => '100.0000',
            'idempotency_key' => 'hotel-folio-partial-payment-0001',
        ];

        // The first payment recognizes the folio, applies the deposit and records the payment.
        $this->actingAs($owner)->withSession($session)
            ->post($paymentUrl, $paymentPayload)
            ->assertRedirect()->assertSessionHasNoErrors();

        $folio = DB::table('hospitality_folios')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('stay_id', $stay->id)
            ->firstOrFail();

        $this->assertDecimalSame('220.0700', $folio->subtotal_amount);
        $this->assertDecimalSame('21.0100', $folio->tax_amount);
        $this->assertDecimalSame('241.0800', $folio->total_amount);
        $this->assertDecimalSame('150.0000', $folio->paid_amount);
        $this->assertSame('partial', $folio->status);
        $this->assertNotNull($folio->recognition_ledger_entry_id);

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
        $taxChartId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', '2300')
            ->value('id');

        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $folio->recognition_ledger_entry_id,
            'chart_account_id' => $receivableChartId,
            'side' => 'debit',
            'amount' => '191.0800',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $folio->recognition_ledger_entry_id,
            'chart_account_id' => $revenueChartId,
            'side' => 'credit',
            'amount' => '220.0700',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $folio->recognition_ledger_entry_id,
            'chart_account_id' => $taxChartId,
            'side' => 'credit',
            'amount' => '21.0100',
        ]);

        $firstPayment = DB::table('hospitality_folio_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('folio_id', $folio->id)
            ->where('payment_type', 'payment')
            ->firstOrFail();

        // Replaying the same payment key cannot add a second payment or journal.
        $this->actingAs($owner)->withSession($session)
            ->post($paymentUrl, $paymentPayload)
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(
            1,
            DB::table('hospitality_folio_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('folio_id', $folio->id)
                ->where('payment_type', 'payment')
                ->count(),
        );
        $this->assertSame(
            2,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', [$folio->recognition_ledger_entry_id, $firstPayment->ledger_entry_id])
                ->count(),
        );

        // A service added after a partial payment is appended to the folio and recognized separately.
        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.folio-items.store', [
                ...$base,
                $stay->id,
            ]), [
                'description' => 'خدمت اضافه پس از پرداخت',
                'quantity' => '1.0000',
                'unit_amount' => '10.0000',
                'tax_rate' => '0.0000',
                'idempotency_key' => 'hotel-extra-service-after-payment-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $folio = DB::table('hospitality_folios')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('stay_id', $stay->id)
            ->firstOrFail();

        $this->assertDecimalSame('230.0700', $folio->subtotal_amount);
        $this->assertDecimalSame('21.0100', $folio->tax_amount);
        $this->assertDecimalSame('251.0800', $folio->total_amount);
        $this->assertDecimalSame('150.0000', $folio->paid_amount);
        $this->assertSame('partial', $folio->status);

        $incrementLedgerEntryId = (int) DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('type', 'journal')
            ->orderByDesc('id')
            ->value('id');

        $this->assertDatabaseHas('ledger_entries', [
            'id' => $incrementLedgerEntryId,
            'amount' => '10.0000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $incrementLedgerEntryId,
            'chart_account_id' => $receivableChartId,
            'side' => 'debit',
            'amount' => '10.0000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $incrementLedgerEntryId,
            'chart_account_id' => $revenueChartId,
            'side' => 'credit',
            'amount' => '10.0000',
        ]);

        $this->actingAs($owner)->withSession($session)
            ->post($paymentUrl, [
                'financial_account_id' => $cashAccount->getKey(),
                'amount' => '101.0800',
                'idempotency_key' => 'hotel-folio-partial-payment-0002',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hospitality_folios', [
            'id' => $folio->id,
            'paid_amount' => '251.0800',
            'total_amount' => '251.0800',
            'status' => 'settled',
        ]);
        $this->assertDatabaseCount('hospitality_folio_payments', 3);

        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.folio.payment_recorded',
            (int) $folio->id,
        );

        // Checkout is allowed only after the actual remaining balance reaches zero.
        $stay = DB::table('hospitality_stays')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('id', $stay->id)
            ->firstOrFail();

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.stays.check-out', [
                ...$base,
                $stay->id,
            ]), [
                'expected_revision' => $stay->revision,
                'idempotency_key' => 'hotel-checkout-settled-first-room-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $stay = DB::table('hospitality_stays')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('id', $stay->id)
            ->firstOrFail();
        $this->assertSame('completed', $stay->status);
        $this->assertNotNull($stay->checked_out_at);

        $folio = DB::table('hospitality_folios')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('stay_id', $stay->id)
            ->firstOrFail();
        $this->assertDecimalSame('230.0700', $folio->subtotal_amount);
        $this->assertDecimalSame('21.0100', $folio->tax_amount);
        $this->assertDecimalSame('251.0800', $folio->total_amount);
        $this->assertDecimalSame('251.0800', $folio->paid_amount);
        $this->assertSame('settled', $folio->status);

        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.stay.checked_out',
            (int) $stay->id,
        );

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.reservations.store', $base), [
                'arrival_date' => '2026-12-05',
                'departure_date' => '2026-12-06',
                'guest_count' => 1,
                'room_id' => $rooms['102']->id,
                'rate_id' => $rateId,
                'guest_name' => 'مهمان دارای جریمه',
                'deposit_amount' => '40.0000',
                'deposit_financial_account_id' => $cashAccount->getKey(),
                'idempotency_key' => 'hotel-reservation-cancel-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $cancelledReservation = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('room_id', $rooms['102']->id)
            ->firstOrFail();

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.reservations.cancel', [
                ...$base,
                $cancelledReservation->id,
            ]), [
                'expected_revision' => 1,
                'reason' => 'لغو با جریمه قراردادی',
                'penalty_amount' => '10.0000',
                'idempotency_key' => 'hotel-cancellation-penalty-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $cancelledReservation = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('id', $cancelledReservation->id)
            ->firstOrFail();

        $penaltyReceivableLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $cancelledReservation->penalty_ledger_entry_id)
            ->where('chart_account_id', $receivableChartId)
            ->where('side', 'debit')
            ->where('amount', '20.0000')
            ->count();

        $this->assertSame(0, $penaltyReceivableLines);
        $this->assertDecimalSame('10.0000', $cancelledReservation->penalty_amount);
        $this->assertDecimalSame('30.0000', $cancelledReservation->deposit_refundable_amount);
        $this->assertSame('cancelled', $cancelledReservation->status);

        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.reservation.cancelled',
            (int) $cancelledReservation->id,
        );

        $refundUrl = route('workspaces.hospitality.reservations.deposit-refunds', [
            ...$base,
            $cancelledReservation->id,
        ]);
        $refundPayload = [
            'financial_account_id' => $cashAccount->getKey(),
            // Legacy or tampered client amounts are ignored; the server refunds the full recorded balance.
            'amount' => '1.0000',
            'idempotency_key' => 'hotel-deposit-refund-0001',
        ];

        $this->actingAs($owner)->withSession($session)
            ->post($refundUrl, $refundPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $refund = DB::table('hospitality_reservation_deposit_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('reservation_id', $cancelledReservation->id)
            ->where('idempotency_key', $refundPayload['idempotency_key'])
            ->firstOrFail();

        $this->assertDecimalSame('30.0000', $refund->amount);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $refund->ledger_entry_id,
            'chart_account_id' => $advanceChartId,
            'side' => 'debit',
            'amount' => '30.0000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $refund->ledger_entry_id,
            'chart_account_id' => $cashChartId,
            'side' => 'credit',
            'amount' => '30.0000',
        ]);
        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $cancelledReservation->id,
            'deposit_refundable_amount' => '0.0000',
        ]);

        // The exact same request is replayed safely; it must not post another journal.
        $this->actingAs($owner)->withSession($session)
            ->post($refundUrl, $refundPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('hospitality_reservation_deposit_refunds', 1);
        $this->assertSame(1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $refund->ledger_entry_id)
            ->count());

        $this->actingAs($owner)->withSession($session)
            ->post($refundUrl, [
                'financial_account_id' => $cashAccount->getKey(),
                'idempotency_key' => 'hotel-deposit-refund-second-attempt-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('reservation');

        $this->assertDatabaseCount('hospitality_reservation_deposit_refunds', 1);
        $this->assertDatabaseHas('hospitality_reservations', [
            'id' => $cancelledReservation->id,
            'deposit_refundable_amount' => '0.0000',
        ]);
        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.reservation.deposit_refunded',
            (int) $cancelledReservation->id,
        );

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.hospitality.housekeeping.store', $base), [
                'room_id' => $rooms['102']->id,
                'task_type' => 'maintenance',
                'priority' => 'urgent',
                'title' => 'تعمیر سیستم تهویه',
                'description' => 'بررسی و تعمیر سیستم تهویه اتاق',
                'idempotency_key' => 'hotel-maintenance-task-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $maintenanceTask = DB::table('hospitality_housekeeping_tasks')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('room_id', $rooms['102']->id)
            ->where('task_type', 'maintenance')
            ->firstOrFail();

        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.housekeeping.created',
            (int) $maintenanceTask->id,
        );

        $this->assertSame('out_of_service', DB::table('hospitality_rooms')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('id', $rooms['102']->id)
            ->value('operational_status'));

        app(CurrentTenant::class)->set($tenant);

        $maintenanceStaff = User::factory()->create();
        $tenant->users()->attach($maintenanceStaff->getKey(), ['role' => 'member']);
        $workspace->users()->attach($maintenanceStaff->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $maintenanceStaff->getKey(),
            'employee',
        );

        $this->actingAs($owner)->withSession($session)
            ->patch(route('workspaces.hospitality.housekeeping.assignee', [
                ...$base,
                $maintenanceTask->id,
            ]), [
                'expected_revision' => 1,
                'assignee_user_id' => $maintenanceStaff->getKey(),
                'idempotency_key' => 'hotel-maintenance-assign-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.housekeeping.assigned',
            (int) $maintenanceTask->id,
        );

        foreach ([
            ['status' => 'in_progress', 'revision' => 2, 'key' => 'hotel-maintenance-start-0001', 'reason' => 'شروع تعمیر'],
            ['status' => 'inspection', 'revision' => 3, 'key' => 'hotel-maintenance-inspection-0001', 'reason' => 'پایان کار فنی و ورود به بازرسی'],
            ['status' => 'completed', 'revision' => 4, 'key' => 'hotel-maintenance-complete-0001', 'reason' => 'بازرسی ایمنی و عملکرد با موفقیت انجام شد'],
        ] as $transition) {
            $this->actingAs($owner)->withSession($session)
                ->patch(route('workspaces.hospitality.housekeeping.status', [
                    ...$base,
                    $maintenanceTask->id,
                ]), [
                    'expected_revision' => $transition['revision'],
                    'next_status' => $transition['status'],
                    'reason' => $transition['reason'],
                    'idempotency_key' => $transition['key'],
                ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertHospitalityAuditBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->getKey(),
            'hospitality.housekeeping.status_changed',
            (int) $maintenanceTask->id,
        );

        $this->assertDatabaseHas('hospitality_housekeeping_tasks', [
            'id' => $maintenanceTask->id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'task_type' => 'maintenance',
            'status' => 'completed',
            'assignee_user_id' => $maintenanceStaff->getKey(),
            'completed_by' => $owner->getKey(),
            'revision' => 5,
        ]);
        $this->assertDatabaseHas('hospitality_rooms', [
            'id' => $rooms['102']->id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'operational_status' => 'ready',
        ]);
        $this->assertSame(5, DB::table('hospitality_housekeeping_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('task_id', $maintenanceTask->id)
            ->count());

        $this->actingAs($owner)->withSession($session)
            ->get(route('workspaces.hospitality.show', $base))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/hospitality/live/index')
                ->where('canSettle', true)
                ->has('financialAccounts')
                ->has('reservations', 2)
                ->where('reservations.0.deposit_refundable_amount', '0.0000')
                ->where('reservations.0.depositRefunds.0.amount', '30.0000')
                ->where('reservations.0.depositRefunds.0.ledgerEntryId', $refund->ledger_entry_id)
                ->has('stays', 1)
            );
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

    public function test_hospitality_subpages_render_the_persisted_live_component_in_the_requested_mode(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'اقامتگاه آزمون مسیرها'],
            ['name' => 'اقامتگاه آزمون مسیرها', 'business_type' => 'hotel', 'currency' => 'USD'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه آزمون',
            'code' => 'HOTEL-ROUTES',
            'status' => 'active',
        ]);
        $session = ['current_tenant_id' => $tenant->getKey()];
        $base = [$workspace->getKey(), $branch->getKey()];

        foreach (['reservations', 'folio', 'housekeeping'] as $mode) {
            $this->actingAs($owner)
                ->withSession($session)
                ->get(route('workspaces.hospitality.'.$mode, $base))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('verticals/hospitality/'.$mode.'/index')
                    ->where('pageMode', $mode)
                    ->where('workspace.id', $workspace->getKey())
                    ->where('branch.id', $branch->getKey()));
        }
    }
}
