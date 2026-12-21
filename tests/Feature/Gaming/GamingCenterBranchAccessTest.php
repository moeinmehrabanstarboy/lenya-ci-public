<?php

namespace Tests\Feature\Gaming;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Gaming\GamingCenterService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GamingCenterBranchAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_manager_can_view_and_manage_only_their_assigned_gaming_branch(): void
    {
        [$owner, $tenant, $workspace, $branchA, $branchB] = $this->scenario();
        $manager = $this->addWorkspaceMember($tenant, $workspace);

        app(ManageBranchMembers::class)->add(
            $branchA,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $service = app(GamingCenterService::class);
        $page = $service->pageData(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $manager,
        );

        $this->assertSame((int) $branchA->getKey(), $page['branch']['id']);
        $this->assertSame(0, $page['stations']->count());

        $stationId = $service->createStation(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $manager,
            [
                'idempotency_key' => 'gaming-branch-a-station-0001',
                'code' => 'BRANCH-A-01',
                'name' => 'ایستگاه شعبه الف',
                'device_type' => 'pc',
                'capacity' => 1,
            ],
        );

        $this->assertDatabaseHas('gaming_stations', [
            'id' => $stationId,
            'branch_id' => $branchA->getKey(),
        ]);

        try {
            $service->pageData(
                (int) $workspace->getKey(),
                (int) $branchB->getKey(),
                $manager,
            );

            $this->fail('A branch manager must not view another branch gaming data.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $this->expectException(AuthorizationException::class);
        $service->createStation(
            (int) $workspace->getKey(),
            (int) $branchB->getKey(),
            $manager,
            [
                'idempotency_key' => 'gaming-branch-b-denied-0001',
                'code' => 'BRANCH-B-01',
                'name' => 'ایستگاه غیرمجاز',
                'device_type' => 'pc',
                'capacity' => 1,
            ],
        );
    }

    public function test_branch_manager_reservations_and_waitlist_are_isolated_to_the_assigned_branch(): void
    {
        [$owner, $tenant, $workspace, $branchA, $branchB] = $this->scenario();
        $manager = $this->addWorkspaceMember($tenant, $workspace);

        app(ManageBranchMembers::class)->add(
            $branchA,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $service = app(GamingCenterService::class);
        $reservationPayload = [
            'idempotency_key' => 'gaming-reservation-a-0001',
            'guest_name' => 'مهمان رزرو شعبه الف',
            'contact' => '09120000000',
            'device_type' => 'pc',
            'party_size' => 1,
            'duration_minutes' => 60,
            'preferred_station_id' => null,
            'starts_at' => now()->addHour()->toIso8601String(),
        ];

        $reservationId = $service->createReservation(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $manager,
            $reservationPayload,
        );

        $this->assertSame($reservationId, $service->createReservation(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $manager,
            $reservationPayload,
        ));

        $reservations = $service->reservationsData(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $manager,
        );

        $this->assertCount(1, $reservations['reservations']);
        $this->assertSame($reservationId, (int) $reservations['reservations'][0]['id']);
        $this->assertSame('pending', $reservations['reservations'][0]['status']);
        $this->assertDatabaseHas('gaming_reservation_events', [
            'reservation_id' => $reservationId,
            'branch_id' => $branchA->getKey(),
            'to_status' => 'pending',
        ]);

        $waitlistPayload = [
            'idempotency_key' => 'gaming-waitlist-a-000001',
            'guest_name' => 'مهمان صف شعبه الف',
            'contact' => '09121111111',
            'device_type' => 'pc',
            'party_size' => 1,
        ];

        $waitlistId = $service->createWaitlistEntry(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $manager,
            $waitlistPayload,
        );

        $this->assertSame($waitlistId, $service->createWaitlistEntry(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $manager,
            $waitlistPayload,
        ));

        $transitionKey = 'gaming-waitlist-ready-0001';
        $service->transitionWaitlistEntry(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $waitlistId,
            $manager,
            1,
            'ready',
            null,
            null,
            $transitionKey,
        );
        $service->transitionWaitlistEntry(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $waitlistId,
            $manager,
            1,
            'ready',
            null,
            null,
            $transitionKey,
        );

        $waitlist = $service->waitlistData(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $manager,
        );

        $this->assertCount(1, $waitlist['entries']);
        $this->assertSame($waitlistId, (int) $waitlist['entries'][0]['id']);
        $this->assertSame('ready', $waitlist['entries'][0]['status']);
        $this->assertDatabaseHas('gaming_waitlist_entries', [
            'id' => $waitlistId,
            'branch_id' => $branchA->getKey(),
            'status' => 'ready',
            'revision' => 2,
        ]);
        $this->assertDatabaseCount('gaming_reservation_events', 1);
        $this->assertDatabaseCount('gaming_waitlist_events', 2);

        $this->assertAuthorizationDenied(
            fn () => $service->reservationsData(
                (int) $workspace->getKey(),
                (int) $branchB->getKey(),
                $manager,
            ),
            'A branch manager must not read reservations from another branch.',
        );
        $this->assertAuthorizationDenied(
            fn () => $service->waitlistData(
                (int) $workspace->getKey(),
                (int) $branchB->getKey(),
                $manager,
            ),
            'A branch manager must not read another branch waitlist.',
        );
        $this->assertAuthorizationDenied(
            fn () => $service->createReservation(
                (int) $workspace->getKey(),
                (int) $branchB->getKey(),
                $manager,
                [...$reservationPayload, 'idempotency_key' => 'gaming-reservation-b-0001'],
            ),
            'A branch manager must not create reservations in another branch.',
        );
        $this->assertAuthorizationDenied(
            fn () => $service->createWaitlistEntry(
                (int) $workspace->getKey(),
                (int) $branchB->getKey(),
                $manager,
                [...$waitlistPayload, 'idempotency_key' => 'gaming-waitlist-b-000001'],
            ),
            'A branch manager must not create waitlist entries in another branch.',
        );
    }

    public function test_workspace_member_with_gaming_view_permission_can_read_without_branch_assignment(): void
    {
        [, $tenant, $workspace, $branchA] = $this->scenario();
        $member = $this->addWorkspaceMember($tenant, $workspace);

        $page = app(GamingCenterService::class)->pageData(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $member,
        );

        $this->assertSame((int) $branchA->getKey(), $page['branch']['id']);
    }

    public function test_workspace_entry_does_not_redirect_to_branch_setup_when_other_active_branches_exist(): void
    {
        [$owner, $tenant, $workspace, $branchA, $branchB] = $this->scenario();
        $manager = $this->addWorkspaceMember($tenant, $workspace);

        app(ManageBranchMembers::class)->add(
            $branchA,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $branchA->update(['status' => 'inactive']);

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.gaming.entry', [
                'workspace' => $workspace->getKey(),
            ]))
            ->assertForbidden();

        $this->assertDatabaseHas('branches', [
            'id' => $branchB->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'active',
        ]);
    }


    public function test_gaming_branch_discovery_rejects_stale_disabled_account_models(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->scenario();
        $staleOwner = User::query()->findOrFail($owner->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        app(GamingCenterService::class)->pageData(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $staleOwner,
        );
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: Branch}
     */
    private function scenario(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growth->getKey(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای گیم‌نت شعب'],
            [
                'name' => 'سازمان گیم‌نت',
                'business_type' => 'gaming_center',
            ],
        );

        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه الف',
            'code' => 'GAMING-A',
            'is_main' => true,
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه ب',
            'code' => 'GAMING-B',
            'is_main' => false,
            'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $branchA, $branchB];
    }

    private function assertAuthorizationDenied(callable $callback, string $message): void
    {
        try {
            $callback();
            $this->fail($message);
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    private function addWorkspaceMember(
        Tenant $tenant,
        Workspace $workspace,
    ): User {
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        return $member;
    }
}
