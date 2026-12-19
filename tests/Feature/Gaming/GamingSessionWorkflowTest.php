<?php

namespace Tests\Feature\Gaming;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Gaming\GamingCenterService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GamingSessionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_station_and_run_an_idempotent_server_timed_session(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.gaming.data', [$workspace->getKey(), $branch->id]))
            ->assertOk()
            ->assertJsonPath('workspace.id', $workspace->getKey())
            ->assertJsonPath('branch.id', $branch->id)
            ->assertJsonCount(0, 'stations');

        $this->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
            'idempotency_key' => 'gaming-station-create-0001',
            'code' => 'PC-01',
            'name' => 'ایستگاه اول',
            'device_type' => 'pc',
            'capacity' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->firstOrFail();
        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.station.created', $station->id);

        $tariffId = $this->createTariff($owner, $tenant, $workspace->getKey(), $branch->id);
        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.tariff.created', $tariffId);

        $startPayload = [
            'tariff_id' => $tariffId,
            'idempotency_key' => 'gaming-start-request-0001',
        ];

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), $startPayload)->assertRedirect()->assertSessionHasNoErrors();

        $session = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('station_id', $station->id)
            ->firstOrFail();

        $this->assertSame('active', $session->status);
        $this->assertNotNull($session->started_at);
        $this->assertNull($session->ended_at);
        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'busy',
            'revision' => 2,
        ]);

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), $startPayload)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseCount('gaming_sessions', 1);
        $this->assertDatabaseCount('gaming_session_events', 1);

        $this->travel(1)->hours();

        $this->patch(route('workspaces.gaming.sessions.end', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]), [
            'expected_revision' => 1,
            'idempotency_key' => 'gaming-end-request-0001',
        ])->assertRedirect(route('workspaces.gaming.sessions', [
            $workspace->getKey(),
            $branch->id,
        ]))->assertSessionHasNoErrors();

        $completed = DB::table('gaming_sessions')->where('id', $session->id)->firstOrFail();
        $this->assertSame('completed', $completed->status);
        $this->assertDatabaseHas('gaming_session_bills', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->id,
            'session_id' => $session->id,
            'status' => 'open',
        ]);
        $this->assertGreaterThan(
            0,
            (float) DB::table('gaming_session_bills')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('session_id', $session->id)
                ->value('total_amount'),
        );
        $this->assertSame(2, (int) $completed->revision);
        $this->assertNotNull($completed->ended_at);
        $this->assertNotNull($completed->duration_seconds);
        $this->assertNull($completed->active_station_key);
        $this->assertGreaterThanOrEqual(0, (int) $completed->duration_seconds);

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'available',
            'revision' => 3,
        ]);

        // The Inertia page must remain renderable after an active PC session
        // becomes a completed session with an unpaid bill.
        $this->get(route('workspaces.gaming.show', [
            $workspace->getKey(),
            $branch->id,
        ]))->assertOk();
        $this->get(route('workspaces.gaming.sessions', [
            $workspace->getKey(),
            $branch->id,
        ]))->assertOk();

        $this->patch(route('workspaces.gaming.sessions.end', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]), [
            'expected_revision' => 1,
            'idempotency_key' => 'gaming-end-request-0001',
        ])->assertRedirect(route('workspaces.gaming.sessions', [
            $workspace->getKey(),
            $branch->id,
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('gaming_sessions', 1);
        $this->assertDatabaseCount('gaming_session_events', 2);
        $this->assertDatabaseCount('gaming_session_bills', 1);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'gaming.session.started',
            'subject_id' => $session->id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'gaming.session.ended',
            'subject_id' => $session->id,
        ]);

        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.session.started', $session->id);
        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.session.ended', $session->id);
    }

    public function test_station_start_auto_selects_one_compatible_tariff_and_requires_a_choice_for_multiple(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->getKey()]);

        $this->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
            'idempotency_key' => 'gaming-auto-station-single-0001',
            'code' => 'AUTO-PC-01',
            'name' => 'ایستگاه تعرفه خودکار',
            'device_type' => 'pc',
            'capacity' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $singleStation = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('name', 'ایستگاه تعرفه خودکار')
            ->firstOrFail();

        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');

        // A tariff for another device type must not make this PC station eligible.
        app(CurrentTenant::class)->set($tenant);
        app(GamingCenterService::class)->createTariff(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'name' => 'تعرفه کنسول',
                'device_type' => 'console',
                'rate_amount' => '15.0000',
                'currency' => $currency,
                'billing_unit_minutes' => 60,
                'minimum_units' => 1,
                'idempotency_key' => 'gaming-auto-console-tariff-0001',
            ],
        );

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $singleStation->id,
        ]), [
            'idempotency_key' => 'gaming-auto-zero-start-0001',
        ])->assertRedirect()->assertSessionHasErrors('tariff_id');

        $this->assertDatabaseCount('gaming_sessions', 0);

        $singleTariffId = $this->createTariff(
            $owner,
            $tenant,
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
        );

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $singleStation->id,
        ]), [
            'idempotency_key' => 'gaming-auto-single-start-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $singleSession = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('station_id', $singleStation->id)
            ->firstOrFail();

        $this->assertSame($singleTariffId, (int) $singleSession->tariff_id);

        app(CurrentTenant::class)->set($tenant);
        $secondTariffId = app(GamingCenterService::class)->createTariff(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'name' => 'تعرفه دوم رایانه',
                'device_type' => 'pc',
                'rate_amount' => '12.0000',
                'currency' => $currency,
                'billing_unit_minutes' => 60,
                'minimum_units' => 1,
                'idempotency_key' => 'gaming-auto-pc-tariff-0002',
            ],
        );

        $this->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
            'idempotency_key' => 'gaming-auto-station-multi-0001',
            'code' => 'AUTO-PC-02',
            'name' => 'ایستگاه چند تعرفه‌ای',
            'device_type' => 'pc',
            'capacity' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $multiStation = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('name', 'ایستگاه چند تعرفه‌ای')
            ->firstOrFail();

        app(CurrentTenant::class)->set($tenant);
        $foreignBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه تعرفه مستقل',
            'code' => 'AUTO-SECOND',
            'is_main' => false,
        ]);
        app(CurrentTenant::class)->set($tenant);
        $foreignTariffId = app(GamingCenterService::class)->createTariff(
            (int) $workspace->getKey(),
            (int) $foreignBranch->getKey(),
            $owner,
            [
                'name' => 'تعرفه شعبه دیگر',
                'device_type' => 'pc',
                'rate_amount' => '18.0000',
                'currency' => $currency,
                'billing_unit_minutes' => 60,
                'minimum_units' => 1,
                'idempotency_key' => 'gaming-auto-foreign-tariff-01',
            ],
        );

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $multiStation->id,
        ]), [
            'idempotency_key' => 'gaming-auto-multi-missing-01',
        ])->assertRedirect()->assertSessionHasErrors('tariff_id');

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $multiStation->id,
        ]), [
            'tariff_id' => $foreignTariffId,
            'idempotency_key' => 'gaming-auto-foreign-selected-01',
        ])->assertRedirect()->assertSessionHasErrors('tariff_id');

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $multiStation->id,
        ]), [
            'tariff_id' => $secondTariffId,
            'idempotency_key' => 'gaming-auto-multi-selected-01',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $multiSession = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('station_id', $multiStation->id)
            ->firstOrFail();

        $this->assertSame($secondTariffId, (int) $multiSession->tariff_id);
        $this->assertDatabaseCount('gaming_sessions', 2);
    }

    public function test_hourly_tariff_is_prorated_to_actual_seconds_instead_of_charging_a_full_minimum_unit(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->getKey()]);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());
        $organizationUpdates = ['currency' => 'IRR'];
        if (Schema::hasColumn('organizations', 'currency_precision')) {
            $organizationUpdates['currency_precision'] = 0;
        }
        if (Schema::hasColumn('organizations', 'rounding_mode')) {
            $organizationUpdates['rounding_mode'] = 'half_up';
        }
        $organization->update($organizationUpdates);

        $this->travelTo(now()->startOfSecond());

        $this->post(route('workspaces.gaming.stations.store', [
            $workspace->getKey(),
            $branch->id,
        ]), [
            'idempotency_key' => 'gaming-prorata-station-0001',
            'code' => 'PS-PRORATA-01',
            'name' => 'پلی‌استیشن محاسبه تناسبی',
            'device_type' => 'pc',
            'capacity' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('name', 'پلی‌استیشن محاسبه تناسبی')
            ->firstOrFail();

        $this->post(route('workspaces.gaming.tariffs.store', [
            $workspace->getKey(),
            $branch->id,
        ]), [
            'name' => 'تعرفه ساعتی با محاسبه ثانیه‌ای',
            'device_type' => 'pc',
            'rate_amount' => '1500000.0000',
            'currency' => 'IRR',
            'billing_unit_minutes' => 60,
            'minimum_units' => 100,
            'idempotency_key' => 'gaming-prorata-tariff-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $tariffId = (int) DB::table('gaming_tariffs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('name', 'تعرفه ساعتی با محاسبه ثانیه‌ای')
            ->value('id');

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            'tariff_id' => $tariffId,
            'idempotency_key' => 'gaming-prorata-start-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $session = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('station_id', $station->id)
            ->firstOrFail();

        $this->travel(29)->seconds();

        $this->patch(route('workspaces.gaming.sessions.end', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]), [
            'expected_revision' => 1,
            'idempotency_key' => 'gaming-prorata-end-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $completed = DB::table('gaming_sessions')
            ->where('id', $session->id)
            ->firstOrFail();

        $this->assertSame(29, (int) $completed->duration_seconds);
        $this->assertDecimalSame('12083.0000', (string) $completed->charge_amount);

        $bill = DB::table('gaming_session_bills')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('session_id', $session->id)
            ->firstOrFail();

        $this->assertDecimalSame('12083.0000', (string) $bill->time_amount);
        $this->assertDecimalSame('12083.0000', (string) $bill->total_amount);
        $this->assertDatabaseHas('gaming_session_bill_items', [
            'bill_id' => $bill->id,
            'line_type' => 'time',
            'total_amount' => '12083.0000',
        ]);
    }

    public function test_waitlist_linked_session_completes_the_entry_and_releases_the_station_on_end(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $session = ['current_tenant_id' => $tenant->getKey()];

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
                'idempotency_key' => 'gaming-waitlist-end-station-0001',
                'code' => 'WL-01',
                'name' => 'ایستگاه صف انتظار',
                'device_type' => 'pc',
                'capacity' => 2,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('name', 'ایستگاه صف انتظار')
            ->firstOrFail();

        $tariffId = $this->createTariff($owner, $tenant, $workspace->getKey(), $branch->id);

        $waitlistPayload = [
            'guest_name' => 'مهمان نشست صف',
            'contact' => '09120000000',
            'device_type' => 'pc',
            'party_size' => 1,
            'idempotency_key' => 'gaming-waitlist-end-entry-0001',
        ];

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.gaming.waitlist.store', [$workspace->getKey(), $branch->id]), $waitlistPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $entry = DB::table('gaming_waitlist_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('idempotency_key', $waitlistPayload['idempotency_key'])
            ->firstOrFail();

        $this->patch(route('workspaces.gaming.waitlist.status', [
            $workspace->getKey(),
            $branch->id,
            $entry->id,
        ]), [
            'expected_revision' => 1,
            'next_status' => 'ready',
            'idempotency_key' => 'gaming-waitlist-end-ready-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->patch(route('workspaces.gaming.waitlist.status', [
            $workspace->getKey(),
            $branch->id,
            $entry->id,
        ]), [
            'expected_revision' => 2,
            'next_status' => 'assigned',
            'station_id' => $station->id,
            'idempotency_key' => 'gaming-waitlist-end-assign-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('gaming_waitlist_entries', [
            'id' => $entry->id,
            'station_id' => $station->id,
            'status' => 'assigned',
            'revision' => 3,
        ]);

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            'tariff_id' => $tariffId,
            'waitlist_entry_id' => $entry->id,
            'idempotency_key' => 'gaming-waitlist-session-start-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $sessionRow = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('waitlist_entry_id', $entry->id)
            ->firstOrFail();

        $this->assertDatabaseHas('gaming_waitlist_entries', [
            'id' => $entry->id,
            'status' => 'in_session',
            'revision' => 4,
        ]);

        $this->patch(route('workspaces.gaming.sessions.end', [
            $workspace->getKey(),
            $branch->id,
            $sessionRow->id,
        ]), [
            'expected_revision' => 1,
            'idempotency_key' => 'gaming-waitlist-session-end-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('gaming_waitlist_entries', [
            'id' => $entry->id,
            'station_id' => $station->id,
            'status' => 'completed',
            'revision' => 5,
        ]);
        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'available',
            'revision' => 3,
        ]);
        $this->assertDatabaseHas('gaming_waitlist_events', [
            'entry_id' => $entry->id,
            'from_status' => 'in_session',
            'to_status' => 'completed',
        ]);
    }

    public function test_active_station_cannot_start_a_second_session_and_stale_end_is_rejected(): void
    {
        [$owner, $tenant, $workspace, $branch, $station, $session] = $this->activeSessionFixture();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.gaming.sessions.start', [
                $workspace->getKey(),
                $branch->id,
                $station->id,
            ]), [
                'tariff_id' => $this->createTariff($owner, $tenant, $workspace->getKey(), $branch->id),
                'idempotency_key' => 'gaming-start-request-0002',
            ])->assertSessionHasErrors('station_id');

        $this->patch(route('workspaces.gaming.sessions.end', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]), [
            'expected_revision' => 9,
            'idempotency_key' => 'gaming-end-request-0002',
        ])->assertStatus(409);

        $this->assertDatabaseHas('gaming_sessions', [
            'id' => $session->id,
            'status' => 'active',
            'revision' => 1,
        ]);
    }

    public function test_members_can_read_but_cannot_write_gaming_operations(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.gaming.data', [$workspace->getKey(), $branch->id]))
            ->assertOk();

        $this->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
            'idempotency_key' => 'gaming-station-member-denied-0001',
            'code' => 'PC-02',
            'name' => 'ایستگاه غیرمجاز',
            'device_type' => 'pc',
            'capacity' => 1,
        ])->assertForbidden();

        $this->assertDatabaseCount('gaming_stations', 0);
    }

    public function test_foreign_branch_ids_are_not_visible_through_a_workspace_gaming_route(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'مرکز بازی دوم'],
            ['name' => 'مرکز بازی دوم', 'business_type' => 'gaming_center'],
        );
        $otherBranch = app(CreateBranch::class)->execute($otherWorkspace, $owner, [
            'name' => 'شعبه دوم',
            'code' => 'OTHER',
            'is_main' => true,
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.gaming.data', [$workspace->getKey(), $otherBranch->id]))
            ->assertNotFound();
    }

    public function test_station_status_transitions_are_reasoned_versioned_and_idempotent(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
                'idempotency_key' => 'gaming-station-status-flow-0001',
                'code' => 'PC-02',
                'name' => 'ایستگاه دوم',
                'device_type' => 'pc',
                'capacity' => 1,
            ])->assertRedirect();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        $payload = [
            'expected_revision' => 1,
            'next_status' => 'needs_review',
            'reason' => 'بررسی فنی تجهیزات',
            'idempotency_key' => 'gaming-station-review-0001',
        ];

        $this->patch(route('workspaces.gaming.stations.status', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), $payload)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'needs_review',
            'revision' => 2,
        ]);
        $this->assertDatabaseHas('gaming_station_events', [
            'station_id' => $station->id,
            'from_status' => 'available',
            'to_status' => 'needs_review',
            'idempotency_key' => $payload['idempotency_key'],
            'reason' => $payload['reason'],
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'gaming.station.status_changed',
            'subject_id' => $station->id,
        ]);
        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.station.status_changed', $station->id);

        $this->patch(route('workspaces.gaming.stations.status', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), $payload)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseCount('gaming_station_events', 1);
        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'needs_review',
            'revision' => 2,
        ]);

        $this->patch(route('workspaces.gaming.stations.status', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            ...$payload,
            'next_status' => 'out_of_service',
            'expected_revision' => 1,
            'idempotency_key' => 'gaming-station-stale-0001',
        ])->assertStatus(409);

        $this->patch(route('workspaces.gaming.stations.status', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            'expected_revision' => 2,
            'next_status' => 'out_of_service',
            'reason' => 'نیازمند تعمیر',
            'idempotency_key' => 'gaming-station-repair-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'out_of_service',
            'revision' => 3,
        ]);

        $this->patch(route('workspaces.gaming.stations.status', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            'expected_revision' => 3,
            'next_status' => 'available',
            'reason' => 'تعمیر انجام شد',
            'idempotency_key' => 'gaming-station-ready-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'available',
            'revision' => 4,
        ]);
    }

    public function test_station_status_cannot_change_while_a_session_is_active(): void
    {
        [$owner, $tenant, $workspace, $branch, $station] = $this->activeSessionFixture();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.gaming.stations.status', [
                $workspace->getKey(),
                $branch->id,
                $station->id,
            ]), [
                'expected_revision' => 2,
                'next_status' => 'needs_review',
                'reason' => 'تغییر وضعیت در زمان نشست',
                'idempotency_key' => 'gaming-station-active-0001',
            ])->assertSessionHasErrors('station_id');

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'busy',
            'revision' => 2,
        ]);
        $this->assertDatabaseCount('gaming_station_events', 0);
    }

    public function test_database_rejects_a_second_active_session_for_the_same_station(): void
    {
        [$owner, $tenant, $workspace, $branch, $station, $session] = $this->activeSessionFixture();

        $this->expectException(QueryException::class);

        DB::table('gaming_sessions')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->id,
            'station_id' => $station->id,
            'active_station_key' => $station->id,
            'created_by' => $owner->getKey(),
            'status' => 'active',
            'revision' => 1,
            'start_idempotency_key' => 'gaming-start-duplicate-0001',
            'start_payload_hash' => hash('sha256', 'duplicate'),
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_time_package_services_and_partial_payments_produce_an_itemized_bill(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->getKey()]);

        $this->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
            'idempotency_key' => 'gaming-package-station-0001',
            'code' => 'PC-PACK',
            'name' => 'ایستگاه بسته زمانی',
            'device_type' => 'pc',
            'capacity' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('name', 'ایستگاه بسته زمانی')
            ->firstOrFail();
        $tariffId = $this->createTariff($owner, $tenant, $workspace->getKey(), $branch->id);

        $packageResponse = $this->post(route('workspaces.gaming.time-packages.store', [$workspace->getKey(), $branch->id]), [
            'tariff_id' => $tariffId,
            'code' => 'PACK-60',
            'name' => 'بسته یک‌ساعته',
            'included_minutes' => 60,
            'package_price' => '15.5000',
            'idempotency_key' => 'gaming-package-create-0001',
        ]);
        $this->assertTrue(
            $packageResponse->isRedirect(),
            'Gaming time-package endpoint returned '.$packageResponse->getStatusCode().': '.$packageResponse->getContent(),
        );
        $packageResponse->assertSessionHasNoErrors();

        $package = DB::table('gaming_time_packages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        $this->post(route('workspaces.gaming.services.store', [$workspace->getKey(), $branch->id]), [
            'code' => 'DRINK-01',
            'name' => 'نوشیدنی',
            'category' => 'drink',
            'unit_name' => 'عدد',
            'unit_price' => '5.2500',
            'idempotency_key' => 'gaming-service-create-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $service = DB::table('gaming_catalog_services')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        $this->post(route('workspaces.gaming.services.store', [$workspace->getKey(), $branch->id]), [
            'name' => 'آب معدنی',
            'category' => 'drink',
            'unit_name' => 'عدد',
            'unit_price' => '2.0000',
            'idempotency_key' => 'gaming-service-create-0002',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $additionalService = DB::table('gaming_catalog_services')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('name', 'آب معدنی')
            ->firstOrFail();

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            'tariff_id' => $tariffId,
            'time_package_id' => $package->id,
            'idempotency_key' => 'gaming-package-session-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $session = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('station_id', $station->id)
            ->firstOrFail();

        $this->post(route('workspaces.gaming.sessions.services.store', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]), [
            'service_id' => $service->id,
            'quantity' => '2.0000',
            'idempotency_key' => 'gaming-session-service-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post(route('workspaces.gaming.sessions.services.store', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]), [
            'service_id' => $additionalService->id,
            'quantity' => '3.0000',
            'idempotency_key' => 'gaming-session-service-0002',
        ])->assertRedirect()->assertSessionHasNoErrors();

        DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('id', $session->id)
            ->update(['started_at' => now()->subMinutes(90)]);

        $this->patch(route('workspaces.gaming.sessions.end', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]), [
            'expected_revision' => 1,
            'idempotency_key' => 'gaming-package-end-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $bill = DB::table('gaming_session_bills')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('session_id', $session->id)
            ->firstOrFail();

        $this->get(route('workspaces.gaming.data', [
            $workspace->getKey(),
            $branch->id,
        ]))
            ->assertOk()
            ->assertJsonPath('sessions.0.status', 'completed')
            ->assertJsonPath('sessions.0.bill.status', 'open')
            ->assertJsonPath('stations.0.activeSession', null);

        $zeroMinorUnitCurrencies = [
            'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'IRR', 'JPY', 'KMF', 'KRW', 'PYG',
            'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
        ];
        $expectedPackageAmount = in_array($bill->currency, $zeroMinorUnitCurrencies, true)
            ? '16.0000'
            : '15.5000';
        $expectedServiceAmount = in_array($bill->currency, $zeroMinorUnitCurrencies, true)
            ? '10.0000'
            : '10.5000';

        $this->assertDecimalSame('37.0000', $bill->total_amount);
        $this->assertDecimalSame('0.0000', $bill->paid_amount);
        $this->assertDatabaseHas('gaming_session_bill_items', [
            'bill_id' => $bill->id,
            'line_type' => 'package',
            'total_amount' => $expectedPackageAmount,
        ]);
        $this->assertDatabaseHas('gaming_session_bill_items', [
            'bill_id' => $bill->id,
            'line_type' => 'overtime',
            'total_amount' => '5.0000',
        ]);
        $this->assertDatabaseHas('gaming_session_bill_items', [
            'bill_id' => $bill->id,
            'line_type' => 'service',
            'total_amount' => $expectedServiceAmount,
        ]);
        $this->assertDatabaseHas('gaming_session_bill_items', [
            'bill_id' => $bill->id,
            'line_type' => 'service',
            'total_amount' => '6.0000',
        ]);
        $this->assertDatabaseCount('gaming_session_bill_items', 4);

        app(CurrentTenant::class)->set($tenant);
        $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
        $this->assertDatabaseCount('financial_accounts', 0);
        $alternateCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'سایر درآمدها',
        );

        $paymentRoute = route('workspaces.gaming.sessions.bills.payments.store', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
            $bill->id,
        ]);
        $paymentBase = [
            'category_id' => $alternateCategory->getKey(),
        ];

        $this->post($paymentRoute, [
            ...$paymentBase,
            'amount' => '20.0000',
            'idempotency_key' => 'gaming-bill-payment-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $category = DB::table('financial_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'income')
            ->where('name', 'اجاره دریافتی')
            ->firstOrFail();
        $this->assertSame(1, (int) $category->is_active);
        $this->assertSame(1, (int) $category->is_system);
        $this->assertSame('income-rent', (string) $category->template_key);

        $personalAccount = DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $personalWorkspace->getKey())
            ->firstOrFail();
        $account = DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('shared_account_id', $personalAccount->id)
            ->firstOrFail();
        $this->assertSame('bank', (string) $personalAccount->type);
        $this->assertSame((int) $personalAccount->id, (int) $personalAccount->shared_account_id);
        $this->assertSame('حساب بانکی مشترک', (string) $personalAccount->name);
        $this->assertDatabaseHas('gaming_session_payments', [
            'bill_id' => $bill->id,
            'category_id' => $category->id,
            'amount' => '20.0000',
        ]);
        $this->assertDatabaseHas('gaming_session_bills', [
            'id' => $bill->id,
            'paid_amount' => '20.0000',
            'status' => 'partial',
        ]);

        $settlementRoute = route('workspaces.gaming.sessions.settlement', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]);
        $settlementPayload = [
            'idempotency_key' => 'gaming-bill-settle-0001',
        ];

        $this->post($settlementRoute, $settlementPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // A retry after the bill has reached zero returns the original payment
        // ledger entry instead of trying to submit a zero-amount payment.
        $this->post($settlementRoute, $settlementPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('gaming_session_bills', [
            'id' => $bill->id,
            'paid_amount' => '37.0000',
            'status' => 'settled',
        ]);
        $this->assertDatabaseCount('gaming_session_payments', 2);
        $this->assertDatabaseCount('ledger_entries', 2);
        $paymentLedgerEntryIds = DB::table('gaming_session_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bill_id', $bill->id)
            ->pluck('ledger_entry_id');
        $this->assertSame(
            2,
            DB::table('gaming_session_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('bill_id', $bill->id)
                ->where('financial_account_id', $account->id)
                ->where('category_id', $category->id)
                ->count(),
        );
        $this->assertDatabaseMissing('gaming_session_payments', [
            'bill_id' => $bill->id,
            'category_id' => $alternateCategory->getKey(),
        ]);
        $this->assertSame(
            2,
            DB::table('ledger_lines')
                ->whereIn('ledger_entry_id', $paymentLedgerEntryIds)
                ->where('category_id', $category->id)
                ->count(),
        );
        $this->assertSame(
            0,
            DB::table('ledger_lines')
                ->whereIn('ledger_entry_id', $paymentLedgerEntryIds)
                ->where('category_id', $alternateCategory->getKey())
                ->count(),
        );
        $this->get(route('workspaces.gaming.data', [
            $workspace->getKey(),
            $branch->id,
        ]))
            ->assertOk()
            ->assertJsonPath('sessions.0.bill.status', 'settled')
            ->assertJsonPath('sessions.0.payments.0.paymentMethod', 'bank')
            ->assertJsonPath('sessions.0.payments.0.financialAccountName', 'حساب بانکی مشترک');
        $this->get(route('personal-finance.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.0.currency', (string) $bill->currency)
                ->where('summary.0.incomeTotal', fn ($value): bool => abs((float) $value - 37.0) < 0.001)
                ->where('summary.0.expenseTotal', fn ($value): bool => abs((float) $value) < 0.001)
                ->has('accounts', 1)
                ->where('accounts.0.balance', fn ($value): bool => abs((float) $value - 37.0) < 0.001)
                ->has('recentTransactions', 2)
                ->where('recentTransactions.0.workspaceName', $workspace->name)
            );
        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.session.bill_paid', $bill->id);
    }

    public function test_station_status_transitions_cannot_bypass_an_active_session_or_start_a_session_while_under_review(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
                'idempotency_key' => 'gaming-status-station-create-0002',
                'code' => 'PC-STATUS-02',
                'name' => 'ایستگاه نشست',
                'device_type' => 'pc',
                'capacity' => 1,
            ])->assertRedirect();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        $statusRoute = route('workspaces.gaming.stations.status', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]);

        $this->patch($statusRoute, [
            'expected_revision' => 1,
            'next_status' => 'needs_review',
            'reason' => 'نیاز به بازبینی',
            'idempotency_key' => 'gaming-status-needs-review-01',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $tariffId = $this->createTariff($owner, $tenant, $workspace->getKey(), $branch->id);

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            'tariff_id' => $tariffId,
            'idempotency_key' => 'gaming-start-review-blocked-01',
        ])->assertSessionHasErrors('station_id');

        $this->assertDatabaseCount('gaming_sessions', 0);

        $this->patch($statusRoute, [
            'expected_revision' => 2,
            'next_status' => 'available',
            'reason' => 'بررسی انجام شد',
            'idempotency_key' => 'gaming-status-restored-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        // A valid tariff is required even after the station becomes available.
        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            'tariff_id' => $tariffId,
            'idempotency_key' => 'gaming-start-after-review-01',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $busyStation = DB::table('gaming_stations')->where('id', $station->id)->firstOrFail();

        $this->patch($statusRoute, [
            'expected_revision' => (int) $busyStation->revision,
            'next_status' => 'needs_review',
            'reason' => 'تغییر نامعتبر هنگام نشست فعال',
            'idempotency_key' => 'gaming-status-busy-blocked-01',
        ])->assertSessionHasErrors('station_id');

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'busy',
        ]);
        $this->assertDatabaseCount('gaming_sessions', 1);
    }

    public function test_members_cannot_change_gaming_station_status(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
                'idempotency_key' => 'gaming-status-station-create-0003',
                'code' => 'PC-STATUS-03',
                'name' => 'ایستگاه دسترسی',
                'device_type' => 'pc',
                'capacity' => 1,
            ])->assertRedirect();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.gaming.stations.status', [
                $workspace->getKey(),
                $branch->id,
                $station->id,
            ]), [
                'expected_revision' => 1,
                'next_status' => 'needs_review',
                'reason' => 'تلاش غیرمجاز',
                'idempotency_key' => 'gaming-status-member-denied-01',
            ])->assertForbidden();

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'available',
            'revision' => 1,
        ]);
        $this->assertDatabaseCount('gaming_station_events', 0);
    }

    public function test_members_with_gaming_view_cannot_read_session_financial_details(): void
    {
        [$owner, $tenant, $workspace, $branch, $station, $session] = $this->activeSessionFixture();

        $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.gaming.sessions.end', [
                $workspace->getKey(),
                $branch->id,
                $session->id,
            ]), [
                'expected_revision' => 1,
                'idempotency_key' => 'gaming-finance-privacy-end-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('gaming_session_bills', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->id,
            'session_id' => $session->id,
        ]);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $response = $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.gaming.data', [$workspace->getKey(), $branch->id]))
            ->assertOk()
            ->assertJsonPath('canViewFinance', false)
            ->assertJsonPath('matchResultsEnabled', true)
            ->assertJsonPath('canCorrectMatchResults', false)
            ->assertJsonPath('sessions.0.chargeAmount', null)
            ->assertJsonPath('sessions.0.currency', null)
            ->assertJsonPath('sessions.0.payment', null)
            ->assertJsonPath('sessions.0.payments', [])
            ->assertJsonPath('sessions.0.bill', null)
            ->assertJsonPath('financialAccounts', [])
            ->assertJsonMissingPath('incomeCategories');

        $this->get(route('workspaces.gaming.reports.data', [
            $workspace->getKey(),
            $branch->id,
            'from' => now()->subDay()->toDateString(),
            'to' => now()->addDay()->toDateString(),
        ]))->assertForbidden();

        $this->assertDatabaseHas('gaming_session_bills', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'session_id' => $session->id,
        ]);
    }

    public function test_operator_can_receive_a_gaming_invoice_without_finance_visibility_or_management(): void
    {
        [$owner, $tenant, $workspace, $branch, $station, $session] = $this->activeSessionFixture();
        $tenantSession = ['current_tenant_id' => $tenant->getKey()];

        // Keep this authorization scenario on a real one-hour invoice;
        // elapsed-time billing intentionally no longer charges a minimum unit.
        DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('id', $session->id)
            ->update(['started_at' => now()->subHour()]);

        $this->actingAs($owner)->withSession($tenantSession)
            ->patch(route('workspaces.gaming.sessions.end', [
                $workspace->getKey(),
                $branch->id,
                $session->id,
            ]), [
                'expected_revision' => 1,
                'idempotency_key' => 'gaming-operator-invoice-end-0001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $bill = DB::table('gaming_session_bills')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('session_id', $session->id)
            ->firstOrFail();

        app(CurrentTenant::class)->set($tenant);
        DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['is_active' => false]);
        DB::table('financial_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'income')
            ->update(['is_active' => false]);

        app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق شعبه اصلی',
            'type' => 'cash',
            'currency' => (string) $bill->currency,
            'branch_id' => $branch->id,
        ]);
        app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'اجاره دریافتی',
        );
        app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق دوم شعبه اصلی',
            'type' => 'cash',
            'currency' => (string) $bill->currency,
            'branch_id' => $branch->id,
        ]);
        app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'سایر درآمدهای گیم‌نت',
        );

        $operator = User::factory()->create();
        $tenant->users()->attach($operator->getKey(), ['role' => 'member']);
        $roleKey = 'gaming-payment-operator-test';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'اپراتور دریافت وجه',
            'permissions' => json_encode([
                'gaming.view',
                'gaming.manage',
                'gaming.payments.receive',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $workspace->users()->attach($operator->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->id,
            'user_id' => $operator->getKey(),
            'role' => 'operator',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($operator)->withSession($tenantSession)
            ->get(route('workspaces.gaming.data', [$workspace->getKey(), $branch->id]))
            ->assertOk()
            ->assertJsonPath('canViewFinance', false)
            ->assertJsonPath('canManageFinance', false)
            ->assertJsonPath('canReceivePayments', true)
            ->assertJsonPath('canManageConfiguration', false)
            ->assertJsonPath('canViewReports', false)
            ->assertJsonPath('canSettle', true)
            ->assertJsonPath('sessions.0.chargeAmount', null)
            ->assertJsonPath('sessions.0.currency', null)
            ->assertJsonPath('sessions.0.bill.totalAmount', (string) $bill->total_amount)
            ->assertJsonPath('sessions.0.bill.paidAmount', (string) $bill->paid_amount)
            ->assertJsonPath('sessions.0.bill.remainingAmount', '10.0000')
            ->assertJsonMissingPath('sessions.0.bill.items')
            ->assertJsonPath('sessions.0.payment', null)
            ->assertJsonPath('sessions.0.payments', [])
            ->assertJsonPath('financialAccounts', [])
            ->assertJsonMissingPath('incomeCategories');

        $this->post(route('workspaces.gaming.tariffs.store', [
            $workspace->getKey(),
            $branch->id,
        ]), [
            'code' => 'OPERATOR-RATE',
            'name' => 'تعرفه غیرمجاز اپراتور',
            'device_type' => 'pc',
            'rate_amount' => '12.0000',
            'currency' => (string) $bill->currency,
            'billing_unit_minutes' => 60,
            'minimum_units' => 1,
            'idempotency_key' => 'gaming-operator-tariff-denied-01',
        ])->assertForbidden();

        $this->post(route('workspaces.gaming.stations.store', [
            $workspace->getKey(),
            $branch->id,
        ]), [
            'idempotency_key' => 'gaming-operator-station-denied-01',
            'code' => 'OPERATOR-PC',
            'name' => 'ایستگاه غیرمجاز اپراتور',
            'device_type' => 'pc',
            'capacity' => 1,
        ])->assertForbidden();
        $this->post(route('workspaces.gaming.sessions.bills.payments.store', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
            $bill->id,
        ]), [
            'amount' => (string) $bill->total_amount,
            'idempotency_key' => 'gaming-operator-payment-ambiguous-01',
        ])->assertSessionHasErrors('payment_configuration');

        $this->assertDatabaseCount('gaming_session_payments', 0);
        $this->assertDatabaseCount('ledger_entries', 0);

        DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('name', 'صندوق دوم شعبه اصلی')
            ->update(['is_active' => false]);
        DB::table('financial_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'سایر درآمدهای گیم‌نت')
            ->update(['is_active' => false]);

        $this->post(route('workspaces.gaming.sessions.bills.payments.store', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
            $bill->id,
        ]), [
            'amount' => (string) $bill->total_amount,
            'idempotency_key' => 'gaming-operator-payment-0001',
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('ledger_entry_id');

        $this->post(route('workspaces.gaming.sessions.bills.payments.store', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
            $bill->id,
        ]), [
            'amount' => (string) $bill->total_amount,
            'idempotency_key' => 'gaming-operator-payment-0001',
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('ledger_entry_id');

        $this->assertDatabaseHas('gaming_session_bills', [
            'id' => $bill->id,
            'paid_amount' => (string) $bill->total_amount,
            'status' => 'settled',
        ]);
        $this->assertDatabaseCount('gaming_session_payments', 1);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertAuditEventBranch(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->id,
            'gaming.session.bill_paid',
            $bill->id,
        );

        $this->get(route('workspaces.gaming.reports.data', [
            $workspace->getKey(),
            $branch->id,
            'from' => now()->subDay()->toDateString(),
            'to' => now()->addDay()->toDateString(),
        ]))->assertForbidden();

        $this->get(route('workspaces.gaming.reports', [
            $workspace->getKey(),
            $branch->id,
        ]))->assertForbidden();
    }

    public function test_billiard_and_playstation_sessions_require_and_persist_winner_and_loser(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->getKey()]);

        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');

        foreach ([
            ['type' => 'billiard', 'code' => 'BIL-01', 'winner' => 'علی', 'loser' => 'رضا'],
            ['type' => 'playstation', 'code' => 'PS-01', 'winner' => 'مینا', 'loser' => 'سارا'],
        ] as $case) {
            $this->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
                'idempotency_key' => 'gaming-result-station-'.$case['type'].'-01',
                'code' => $case['code'],
                'name' => $case['type'] === 'billiard' ? 'میز بیلیارد شماره یک' : 'پلی‌استیشن شماره یک',
                'device_type' => $case['type'],
                'capacity' => 2,
            ])->assertRedirect()->assertSessionHasNoErrors();

            $station = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('name', $case['type'] === 'billiard' ? 'میز بیلیارد شماره یک' : 'پلی‌استیشن شماره یک')
                ->firstOrFail();

            $this->post(route('workspaces.gaming.tariffs.store', [$workspace->getKey(), $branch->id]), [
                'code' => 'RATE-'.strtoupper($case['type']),
                'name' => 'تعرفه '.$case['type'],
                'device_type' => $case['type'],
                'rate_amount' => '10.0000',
                'currency' => $currency,
                'billing_unit_minutes' => 60,
                'minimum_units' => 1,
                'idempotency_key' => 'gaming-result-tariff-'.$case['type'].'-01',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $tariffId = (int) DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('name', 'تعرفه '.$case['type'])
                ->value('id');

            $this->post(route('workspaces.gaming.sessions.start', [
                $workspace->getKey(),
                $branch->id,
                $station->id,
            ]), [
                'tariff_id' => $tariffId,
                'idempotency_key' => 'gaming-result-start-'.$case['type'].'-01',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $session = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('station_id', $station->id)
                ->firstOrFail();

            $endRoute = route('workspaces.gaming.sessions.end', [
                $workspace->getKey(),
                $branch->id,
                $session->id,
            ]);

            $this->patch($endRoute, [
                'expected_revision' => 1,
                'idempotency_key' => 'gaming-result-missing-'.$case['type'].'-01',
            ])->assertRedirect()->assertSessionHasErrors('winner_name');

            $this->patch($endRoute, [
                'expected_revision' => 1,
                'winner_name' => $case['winner'],
                'loser_name' => $case['winner'],
                'idempotency_key' => 'gaming-result-same-name-'.$case['type'].'-01',
            ])->assertRedirect()->assertSessionHasErrors('loser_name');

            $this->assertDatabaseHas('gaming_sessions', [
                'id' => $session->id,
                'status' => 'active',
            ]);
            $this->assertDatabaseMissing('gaming_session_results', [
                'session_id' => $session->id,
            ]);

            $this->travel(1)->hours();

            $this->patch($endRoute, [
                'expected_revision' => 1,
                'winner_name' => $case['winner'],
                'loser_name' => $case['loser'],
                'idempotency_key' => 'gaming-result-end-'.$case['type'].'-01',
            ])->assertRedirect(route('workspaces.gaming.sessions', [
                $workspace->getKey(),
                $branch->id,
            ]))->assertSessionHasNoErrors();

            $this->assertDatabaseHas('gaming_session_results', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'session_id' => $session->id,
                'winner_name' => $case['winner'],
                'loser_name' => $case['loser'],
                'recorded_by' => $owner->getKey(),
            ]);
            $this->assertDatabaseHas('gaming_sessions', [
                'id' => $session->id,
                'status' => 'completed',
            ]);
            $this->assertDatabaseHas('gaming_session_bills', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'session_id' => $session->id,
                'status' => 'open',
            ]);
            $this->assertGreaterThan(
                0,
                (float) DB::table('gaming_session_bills')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('session_id', $session->id)
                    ->value('total_amount'),
            );
            $this->assertDatabaseHas('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'gaming.session.result_recorded',
                'subject_type' => 'gaming_session_result',
            ]);

            // Rendering after both match-result and session completion is the
            // server-side counterpart of the dialog's white-screen regression.
            $this->get(route('workspaces.gaming.show', [
                $workspace->getKey(),
                $branch->id,
            ]))->assertOk();
            $this->get(route('workspaces.gaming.sessions', [
                $workspace->getKey(),
                $branch->id,
            ]))->assertOk();

            $result = DB::table('gaming_session_results')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('session_id', $session->id)
                ->firstOrFail();

            try {
                DB::table('gaming_session_results')
                    ->where('id', $result->id)
                    ->update(['winner_name' => 'نتیجه دست‌کاری‌شده']);

                $this->fail('A recorded gaming result must be immutable.');
            } catch (QueryException) {
                $this->assertDatabaseHas('gaming_session_results', [
                    'id' => $result->id,
                    'winner_name' => $case['winner'],
                    'loser_name' => $case['loser'],
                ]);
            }

            try {
                DB::table('gaming_session_results')
                    ->where('id', $result->id)
                    ->delete();

                $this->fail('A recorded gaming result must not be deleted.');
            } catch (QueryException) {
                $this->assertDatabaseHas('gaming_session_results', [
                    'id' => $result->id,
                    'winner_name' => $case['winner'],
                    'loser_name' => $case['loser'],
                ]);
            }

        }

        // Earlier setup requests share Laravel's authenticated throttle key in this test process.
        RateLimiter::clear('throttle:'.$owner->getAuthIdentifier());

        $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.gaming.data', [$workspace->getKey(), $branch->id]))
            ->assertOk()
            ->assertJsonPath('matchResultsEnabled', true)
            ->assertJsonPath('canCorrectMatchResults', true)
            ->assertJsonFragment(['winnerName' => 'علی', 'loserName' => 'رضا'])
            ->assertJsonFragment(['winnerName' => 'مینا', 'loserName' => 'سارا']);

        $this->get(route('workspaces.gaming.reports.data', [
            $workspace->getKey(),
            $branch->id,
            'from' => now()->subDay()->toDateString(),
            'to' => now()->addDay()->toDateString(),
        ]))
            ->assertOk()
            ->assertJsonPath('canViewFinance', true)
            ->assertJsonPath('summary.completedSessions', 2)
            ->assertJsonPath('summary.matchResults', 2)
            ->assertJsonPath('financial.currency', $currency);
    }

    public function test_recorded_match_result_corrections_are_authorized_append_only_and_revisioned(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->getKey()]);

        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');

        $this->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
            'idempotency_key' => 'gaming-correction-station-0001',
            'code' => 'PS-CORRECT-01',
            'name' => 'پلی‌استیشن اصلاح نتیجه',
            'device_type' => 'playstation',
            'capacity' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('name', 'پلی‌استیشن اصلاح نتیجه')
            ->firstOrFail();

        $this->post(route('workspaces.gaming.tariffs.store', [$workspace->getKey(), $branch->id]), [
            'code' => 'RATE-PS-CORRECT',
            'name' => 'تعرفه اصلاح نتیجه',
            'device_type' => 'playstation',
            'rate_amount' => '10.0000',
            'currency' => $currency,
            'billing_unit_minutes' => 60,
            'minimum_units' => 1,
            'idempotency_key' => 'gaming-correction-tariff-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $tariffId = (int) DB::table('gaming_tariffs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('name', 'تعرفه اصلاح نتیجه')
            ->value('id');

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            'tariff_id' => $tariffId,
            'idempotency_key' => 'gaming-correction-start-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $session = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('station_id', $station->id)
            ->firstOrFail();

        $this->patch(route('workspaces.gaming.sessions.end', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]), [
            'expected_revision' => 1,
            'winner_name' => 'مینا',
            'loser_name' => 'سارا',
            'idempotency_key' => 'gaming-correction-end-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $correctionRoute = route('workspaces.gaming.sessions.results.correct', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]);
        $correctionPayload = [
            'expected_revision' => 1,
            'winner_name' => 'نرگس',
            'loser_name' => 'سارا',
            'reason' => 'بازبینی رسمی نتیجه توسط مدیر شعبه',
            'idempotency_key' => 'gaming-result-correction-ps-0001',
        ];

        $this->post($correctionRoute, $correctionPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('gaming_session_results', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->id,
            'session_id' => $session->id,
            'winner_name' => 'مینا',
            'loser_name' => 'سارا',
            'recorded_by' => $owner->getKey(),
        ]);
        $this->assertDatabaseHas('gaming_session_result_corrections', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->id,
            'session_id' => $session->id,
            'revision' => 2,
            'previous_winner_name' => 'مینا',
            'previous_loser_name' => 'سارا',
            'winner_name' => 'نرگس',
            'loser_name' => 'سارا',
            'actor_user_id' => $owner->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'gaming.session.result_corrected',
            'subject_type' => 'gaming_session_result_correction',
        ]);
        $auditEvent = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'gaming.session.result_corrected')
            ->firstOrFail();
        $this->assertEqualsCanonicalizing([
            'branch_id' => $branch->id,
            'session_id' => $session->id,
            'revision' => 2,
        ], json_decode((string) $auditEvent->metadata, true, 512, JSON_THROW_ON_ERROR));

        $this->post($correctionRoute, $correctionPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('gaming_session_result_corrections')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('session_id', $session->id)
            ->count());

        $this->post($correctionRoute, [
            ...$correctionPayload,
            'winner_name' => 'امیر',
        ])->assertRedirect()->assertSessionHasErrors('idempotency_key');

        $this->post($correctionRoute, [
            ...$correctionPayload,
            'winner_name' => 'امیر',
            'expected_revision' => 1,
            'idempotency_key' => 'gaming-result-correction-stale-0001',
        ])->assertStatus(409);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $this->actingAs($member)->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post($correctionRoute, [
                ...$correctionPayload,
                'expected_revision' => 2,
                'winner_name' => 'امیر',
                'idempotency_key' => 'gaming-result-correction-forbidden-0001',
            ])
            ->assertForbidden();

        $correction = DB::table('gaming_session_result_corrections')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('session_id', $session->id)
            ->firstOrFail();

        try {
            DB::table('gaming_session_result_corrections')
                ->where('id', $correction->id)
                ->update(['reason' => 'دست‌کاری تاریخچه']);

            $this->fail('A recorded gaming result correction must be immutable.');
        } catch (QueryException) {
            $this->assertDatabaseHas('gaming_session_result_corrections', [
                'id' => $correction->id,
                'reason' => 'بازبینی رسمی نتیجه توسط مدیر شعبه',
            ]);
        }

        try {
            DB::table('gaming_session_result_corrections')
                ->where('id', $correction->id)
                ->delete();

            $this->fail('A recorded gaming result correction must not be deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('gaming_session_result_corrections', [
                'id' => $correction->id,
                'winner_name' => 'نرگس',
            ]);
        }

        $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.gaming.data', [$workspace->getKey(), $branch->id]))
            ->assertOk()
            ->assertJsonFragment([
                'winnerName' => 'نرگس',
                'loserName' => 'سارا',
                'revision' => 2,
            ])
            ->assertJsonPath('matchResultsEnabled', true)
            ->assertJsonPath('canCorrectMatchResults', true)
            ->assertJsonFragment([
                'previousWinnerName' => 'مینا',
                'previousLoserName' => 'سارا',
            ]);
    }

    public function test_reservation_and_waitlist_audit_events_are_bound_to_the_active_branch(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $session = ['current_tenant_id' => $tenant->getKey()];

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
                'idempotency_key' => 'gaming-audit-station-0001',
                'code' => 'AUDIT-01',
                'name' => 'ایستگاه ممیزی',
                'device_type' => 'pc',
                'capacity' => 1,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        $organizationTimezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $organizationTimezone = $organizationTimezone !== ''
            ? $organizationTimezone
            : config('app.timezone');

        $reservationPayload = [
            'guest_name' => 'مهمان رزرو',
            'contact' => '09120000000',
            'device_type' => 'pc',
            'party_size' => 1,
            'duration_minutes' => 60,
            'preferred_station_id' => $station->id,
            'starts_at' => now($organizationTimezone)->addHours(2)->toDateTimeString(),
            'idempotency_key' => 'gaming-audit-reservation-0001',
        ];

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.gaming.reservations.store', [$workspace->getKey(), $branch->id]), $reservationPayload)
            ->assertRedirect()->assertSessionHasNoErrors();

        $reservation = DB::table('gaming_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('idempotency_key', $reservationPayload['idempotency_key'])
            ->firstOrFail();

        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.reservation.created', $reservation->id);

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.gaming.reservations.confirm', [
                $workspace->getKey(), $branch->id, $reservation->id,
            ]), [
                'expected_revision' => 1,
                'station_id' => $station->id,
                'idempotency_key' => 'gaming-audit-reservation-confirm-001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.reservation.confirmed', $reservation->id);

        $this->actingAs($owner)->withSession($session)
            ->patch(route('workspaces.gaming.reservations.status', [
                $workspace->getKey(), $branch->id, $reservation->id,
            ]), [
                'expected_revision' => 2,
                'next_status' => 'cancelled',
                'reason' => 'درخواست لغو مهمان',
                'idempotency_key' => 'gaming-audit-reservation-cancel-001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.reservation.status_changed', $reservation->id);

        $waitlistPayload = [
            'guest_name' => 'مهمان صف',
            'contact' => '09121111111',
            'device_type' => 'pc',
            'party_size' => 2,
            'idempotency_key' => 'gaming-audit-waitlist-0001',
        ];

        $this->actingAs($owner)->withSession($session)
            ->post(route('workspaces.gaming.waitlist.store', [$workspace->getKey(), $branch->id]), $waitlistPayload)
            ->assertRedirect()->assertSessionHasNoErrors();

        $entry = DB::table('gaming_waitlist_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('idempotency_key', $waitlistPayload['idempotency_key'])
            ->firstOrFail();

        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.waitlist.created', $entry->id);

        $this->actingAs($owner)->withSession($session)
            ->patch(route('workspaces.gaming.waitlist.status', [
                $workspace->getKey(), $branch->id, $entry->id,
            ]), [
                'expected_revision' => 1,
                'next_status' => 'ready',
                'idempotency_key' => 'gaming-audit-waitlist-ready-001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertAuditEventBranch($tenant->getKey(), $workspace->getKey(), $branch->id, 'gaming.waitlist.status_changed', $entry->id);
    }

    private function assertAuditEventBranch(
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

        $this->assertNotNull($event, "Missing Audit event {$eventKey} for subject {$subjectId}.");
        $metadata = json_decode((string) $event->metadata, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($branchId, (int) ($metadata['branch_id'] ?? 0));
    }

    private function activeSessionFixture(): array
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
                'idempotency_key' => 'gaming-station-active-fixture-0001',
                'code' => 'PC-01',
                'name' => 'ایستگاه اول',
                'device_type' => 'pc',
                'capacity' => 1,
            ])->assertRedirect();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        app(CurrentTenant::class)->set($tenant);

        $tariffId = $this->createTariff($owner, $tenant, $workspace->getKey(), $branch->id);

        app(GamingCenterService::class)->startSession(
            $workspace->getKey(),
            $branch->id,
            $station->id,
            $tariffId,
            $owner,
            'gaming-start-request-0001',
        );

        $session = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        return [$owner, $tenant, $workspace, $branch, $station, $session];
    }

    public function test_station_and_tariff_codes_are_generated_per_device_type_and_branch(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $session = ['current_tenant_id' => $tenant->getKey()];

        $createStation = function (int $branchId, string $key, string $name, string $deviceType) use ($owner, $session, $workspace): void {
            $this->actingAs($owner)
                ->withSession($session)
                ->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branchId]), [
                    'idempotency_key' => $key,
                    'name' => $name,
                    'device_type' => $deviceType,
                    'capacity' => 1,
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        };

        $createStation((int) $branch->getKey(), 'auto-gaming-pc-station-0001', 'رایانه خودکار اول', 'pc');
        $createStation((int) $branch->getKey(), 'auto-gaming-pc-station-0002', 'رایانه خودکار دوم', 'pc');
        $createStation((int) $branch->getKey(), 'auto-gaming-con-station-01', 'کنسول خودکار اول', 'console');
        $createStation((int) $branch->getKey(), 'auto-gaming-ps-station-0001', 'پلی‌استیشن خودکار', 'playstation');
        $createStation((int) $branch->getKey(), 'auto-gaming-bil-station-001', 'بیلیارد خودکار', 'billiard');
        $createStation((int) $branch->getKey(), 'auto-gaming-sim-station-001', 'شبیه‌ساز خودکار', 'simulator');

        foreach ([
            ['PC-01', 'رایانه خودکار اول'],
            ['PC-02', 'رایانه خودکار دوم'],
            ['CON-01', 'کنسول خودکار اول'],
            ['PS-01', 'پلی‌استیشن خودکار'],
            ['BIL-01', 'بیلیارد خودکار'],
            ['SIM-01', 'شبیه‌ساز خودکار'],
        ] as [$code, $name]) {
            $this->assertDatabaseHas('gaming_stations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'code' => $code,
                'name' => $name,
            ]);
        }

        // A manually-created legacy code must advance the sequence instead of colliding.
        $createStation((int) $branch->getKey(), 'legacy-gaming-pc-station-0001', 'رایانه کد قدیمی', 'pc');
        $legacyStation = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('name', 'رایانه کد قدیمی')
            ->firstOrFail();

        DB::table('gaming_stations')
            ->where('id', $legacyStation->id)
            ->update(['code' => 'PC-07']);

        $createStation((int) $branch->getKey(), 'auto-gaming-pc-station-0003', 'رایانه پس از کد قدیمی', 'pc');
        $this->assertDatabaseHas('gaming_stations', [
            'id' => $legacyStation->id,
            'code' => 'PC-07',
        ]);
        $this->assertDatabaseHas('gaming_stations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'code' => 'PC-08',
            'name' => 'رایانه پس از کد قدیمی',
        ]);

        app(CurrentTenant::class)->set($tenant);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم',
            'code' => 'SECOND',
            'is_main' => false,
            'status' => 'active',
        ]);
        $createStation((int) $secondBranch->getKey(), 'auto-gaming-second-branch-pc-01', 'رایانه شعبه دوم', 'pc');
        $this->assertDatabaseHas('gaming_stations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $secondBranch->getKey(),
            'code' => 'PC-01',
            'name' => 'رایانه شعبه دوم',
        ]);

        $createStation((int) $branch->getKey(), 'auto-gaming-custom-type-001', 'دستگاه آرکید', 'arcade');
        $createStation((int) $branch->getKey(), 'auto-gaming-custom-type-002', 'دستگاه واقعیت مجازی', 'vr');

        $customCodes = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->whereIn('name', ['دستگاه آرکید', 'دستگاه واقعیت مجازی'])
            ->orderBy('name')
            ->pluck('code')
            ->all();

        $this->assertCount(2, $customCodes);
        $this->assertNotSame($customCodes[0], $customCodes[1]);
        $this->assertStringStartsWith('DEV-', $customCodes[0]);
        $this->assertStringStartsWith('DEV-', $customCodes[1]);

        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');
        app(CurrentTenant::class)->set($tenant);
        $service = app(GamingCenterService::class);

        $tariffOne = $service->createTariff((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'name' => 'تعرفه رایانه اول',
            'device_type' => 'pc',
            'rate_amount' => '10',
            'currency' => $currency,
            'billing_unit_minutes' => 60,
            'minimum_units' => 1,
            'idempotency_key' => 'auto-gaming-pc-tariff-0001',
        ]);
        $tariffTwo = $service->createTariff((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'name' => 'تعرفه رایانه دوم',
            'device_type' => 'pc',
            'rate_amount' => '12',
            'currency' => $currency,
            'billing_unit_minutes' => 60,
            'minimum_units' => 1,
            'idempotency_key' => 'auto-gaming-pc-tariff-0002',
        ]);
        $consoleTariff = $service->createTariff((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'name' => 'تعرفه کنسول',
            'device_type' => 'console',
            'rate_amount' => '15',
            'currency' => $currency,
            'billing_unit_minutes' => 60,
            'minimum_units' => 1,
            'idempotency_key' => 'auto-gaming-console-tariff-01',
        ]);

        $this->assertDatabaseHas('gaming_tariffs', ['id' => $tariffOne, 'code' => 'TAR-PC-01']);
        $this->assertDatabaseHas('gaming_tariffs', ['id' => $tariffTwo, 'code' => 'TAR-PC-02']);
        $this->assertDatabaseHas('gaming_tariffs', ['id' => $consoleTariff, 'code' => 'TAR-CON-01']);
        $pcPackageOne = $service->createTimePackage((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'tariff_id' => $tariffOne,
            'name' => 'بسته رایانه اول',
            'included_minutes' => 120,
            'package_price' => '20',
            'idempotency_key' => 'auto-gaming-pc-package-0001',
        ]);
        $pcPackageTwo = $service->createTimePackage((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'tariff_id' => $tariffTwo,
            'name' => 'بسته رایانه دوم',
            'included_minutes' => 180,
            'package_price' => '25',
            'idempotency_key' => 'auto-gaming-pc-package-0002',
        ]);
        $consolePackage = $service->createTimePackage((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'tariff_id' => $consoleTariff,
            'name' => 'بسته کنسول',
            'included_minutes' => 90,
            'package_price' => '18',
            'idempotency_key' => 'auto-gaming-console-package-001',
        ]);

        $this->assertDatabaseHas('gaming_time_packages', ['id' => $pcPackageOne, 'code' => 'PKG-PC-01']);
        $this->assertDatabaseHas('gaming_time_packages', ['id' => $pcPackageTwo, 'code' => 'PKG-PC-02']);
        $this->assertDatabaseHas('gaming_time_packages', ['id' => $consolePackage, 'code' => 'PKG-CON-01']);

        $catalogService = $service->createCatalogService((int) $workspace->getKey(), (int) $branch->getKey(), $owner, [
            'name' => 'نوشیدنی آزمایشی',
            'category' => 'drink',
            'unit_name' => 'عدد',
            'unit_price' => '5',
            'idempotency_key' => 'auto-gaming-catalog-service-001',
        ]);
        $this->assertDatabaseHas('gaming_catalog_services', [
            'id' => $catalogService,
            'branch_id' => $branch->getKey(),
            'code' => 'SVC-01',
        ]);
    }

    private function createTariff(User $owner, Tenant $tenant, int $workspaceId, int $branchId): int
    {
        app(CurrentTenant::class)->set($tenant);

        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->value('currency');

        return app(GamingCenterService::class)->createTariff(
            $workspaceId,
            $branchId,
            $owner,
            [
                'code' => 'PC-HOURLY',
                'name' => 'تعرفه ساعتی رایانه',
                'device_type' => 'pc',
                'rate_amount' => '10.0000',
                'currency' => $currency,
                'billing_unit_minutes' => 60,
                'minimum_units' => 1,
                'idempotency_key' => 'gaming-test-tariff-0001',
            ],
        );
    }

    private function gamingWorkspace(): array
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
            ['name' => 'مرکز بازی آزمایشی'],
            ['name' => 'مرکز بازی آزمایشی', 'business_type' => 'gaming_center'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی',
            'code' => 'MAIN',
            'is_main' => true,
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }

    public function test_gaming_subpages_render_the_persisted_live_component_in_the_requested_mode(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();
        $session = ['current_tenant_id' => $tenant->getKey()];
        $base = [$workspace->getKey(), $branch->getKey()];

        foreach (['sessions', 'stations', 'tariffs'] as $mode) {
            $this->actingAs($owner)
                ->withSession($session)
                ->get(route('workspaces.gaming.'.$mode, $base))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('verticals/gaming/'.$mode.'/index')
                    ->where('pageMode', $mode)
                    ->where('workspace.id', $workspace->getKey())
                    ->where('branch.id', $branch->getKey()));
        }
    }
}
