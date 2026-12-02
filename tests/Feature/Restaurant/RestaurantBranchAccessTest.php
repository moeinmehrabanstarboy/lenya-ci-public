<?php

namespace Tests\Feature\Restaurant;

use App\Models\Plan;
use App\Models\User;
use App\Services\Restaurant\RestaurantService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantBranchAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_manager_can_manage_only_their_assigned_restaurant_branch(): void
    {
        [$owner, $tenant, $workspace, $branchA, $branchB] = $this->scenario();
        $manager = $this->addWorkspaceMember($tenant, $workspace);

        app(ManageBranchMembers::class)->add(
            $branchA,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $service = app(RestaurantService::class);
        $areaId = $service->createDiningArea(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $manager,
            'سالن شعبه الف',
        );

        $this->assertDatabaseHas('restaurant_dining_areas', [
            'id' => $areaId,
            'branch_id' => $branchA->getKey(),
        ]);

        $page = $service->pageData(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $manager,
        );

        $this->assertSame(
            [$areaId],
            $page['areas']->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );

        try {
            $service->pageData(
                (int) $workspace->getKey(),
                (int) $branchB->getKey(),
                $manager,
            );

            $this->fail('A branch manager must not view another branch restaurant data.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $this->expectException(AuthorizationException::class);
        $service->createDiningArea(
            (int) $workspace->getKey(),
            (int) $branchB->getKey(),
            $manager,
            'سالن غیرمجاز',
        );
    }

    public function test_workspace_member_with_restaurant_view_permission_can_read_without_branch_assignment(): void
    {
        [, $tenant, $workspace, $branchA] = $this->scenario();
        $member = $this->addWorkspaceMember($tenant, $workspace);

        $page = app(RestaurantService::class)->pageData(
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
            ['name' => 'فضای رستوران شعب'],
            [
                'name' => 'سازمان رستوران',
                'business_type' => 'restaurant',
            ],
        );

        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه الف',
            'code' => 'RESTAURANT-A',
            'is_main' => true,
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه ب',
            'code' => 'RESTAURANT-B',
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
