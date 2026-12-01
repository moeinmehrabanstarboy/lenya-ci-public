<?php

namespace Tests\Feature\Gaming;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $startPayload = ['idempotency_key' => 'gaming-start-request-0001'];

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

        $this->patch(route('workspaces.gaming.sessions.end', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]), [
            'expected_revision' => 1,
            'idempotency_key' => 'gaming-end-request-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $completed = DB::table('gaming_sessions')->where('id', $session->id)->firstOrFail();
        $this->assertSame('completed', $completed->status);
        $this->assertSame(2, (int) $completed->revision);
        $this->assertNotNull($completed->ended_at);
        $this->assertNotNull($completed->duration_seconds);
        $this->assertGreaterThanOrEqual(0, (int) $completed->duration_seconds);

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'available',
            'revision' => 3,
        ]);

        $this->patch(route('workspaces.gaming.sessions.end', [
            $workspace->getKey(),
            $branch->id,
            $session->id,
        ]), [
            'expected_revision' => 1,
            'idempotency_key' => 'gaming-end-request-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseCount('gaming_sessions', 1);
        $this->assertDatabaseCount('gaming_session_events', 2);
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

    public function test_station_status_transitions_are_revisioned_audited_and_idempotent(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
                'code' => 'PC-STATUS-01',
                'name' => 'ایستگاه کنترل وضعیت',
                'device_type' => 'pc',
                'capacity' => 1,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        $payload = [
            'expected_revision' => 1,
            'next_status' => 'needs_review',
            'reason' => 'بررسی دوره‌ای تجهیزات',
            'idempotency_key' => 'gaming-station-review-0001',
        ];

        $route = route('workspaces.gaming.stations.status', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]);

        $this->patch($route, $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'needs_review',
            'revision' => 2,
        ]);
        $this->assertDatabaseHas('gaming_station_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->id,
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

        // The same key and payload is a safe retry and must not add another event.
        $this->patch($route, $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('gaming_station_events', 1);

        // A key cannot be reused for a different transition payload.
        $this->patch($route, [
            ...$payload,
            'next_status' => 'out_of_service',
            'expected_revision' => 2,
            'reason' => 'درخواست متفاوت',
        ])->assertSessionHasErrors('idempotency_key');

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $station->id,
            'status' => 'needs_review',
            'revision' => 2,
        ]);
        $this->assertDatabaseCount('gaming_station_events', 1);
    }

    public function test_station_status_transitions_cannot_bypass_an_active_session_or_start_a_session_while_under_review(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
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

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            'idempotency_key' => 'gaming-start-review-blocked-01',
        ])->assertSessionHasErrors('station_id');

        $this->assertDatabaseCount('gaming_sessions', 0);

        $this->patch($statusRoute, [
            'expected_revision' => 2,
            'next_status' => 'available',
            'reason' => 'بررسی انجام شد',
            'idempotency_key' => 'gaming-status-restored-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->id,
            $station->id,
        ]), [
            'idempotency_key' => 'gaming-start-after-review-01',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $busyStation = DB::table('gaming_stations')->where('id', $station->id)->firstOrFail();

        $this->patch($statusRoute, [
            'expected_revision' => (int) $busyStation->revision,
            'next_status' => 'needs_review',
            'reason' => 'تغییر نامعتبر هنگام نشست فعال',
            'idempotency_key' => 'gaming-status-busy-blocked-01',
        ])->assertSessionHasErrors('status');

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

    private function activeSessionFixture(): array
    {
        [$owner, $tenant, $workspace, $branch] = $this->gamingWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.gaming.stations.store', [$workspace->getKey(), $branch->id]), [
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

        app(\App\Services\Gaming\GamingCenterService::class)->startSession(
            $workspace->getKey(),
            $branch->id,
            $station->id,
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
}
