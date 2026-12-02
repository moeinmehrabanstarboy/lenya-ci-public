<?php

namespace Tests\Feature\Gaming;

use App\Models\Plan;
use App\Models\User;
use App\Services\Gaming\GamingCenterService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    /**
     * @return array{0: User, 1: \App\Models\Tenant, 2: \App\Models\Workspace, 3: \App\Models\Branch, 4: \App\Models\Branch}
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

    private function addWorkspaceMember(
        \App\Models\Tenant $tenant,
        \App\Models\Workspace $workspace,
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
