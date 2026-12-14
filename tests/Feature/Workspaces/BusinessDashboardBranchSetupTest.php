<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessDashboardBranchSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_gaming_entry_redirects_to_branch_setup_when_no_active_branch_exists(): void
    {
        [$owner, $tenant, $workspace] = $this->branchlessWorkspace('gaming_center');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.gaming.entry', ['workspace' => $workspace->getKey()]))
            ->assertRedirect(route('workspaces.branches.index', ['workspace' => $workspace->getKey()]));
    }

    public function test_hospitality_entry_redirects_to_branch_setup_when_no_active_branch_exists(): void
    {
        [$owner, $tenant, $workspace] = $this->branchlessWorkspace('hotel');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.hospitality.entry', ['workspace' => $workspace->getKey()]))
            ->assertRedirect(route('workspaces.branches.index', ['workspace' => $workspace->getKey()]));
    }

    public function test_restaurant_entry_redirects_to_branch_setup_when_no_active_branch_exists(): void
    {
        [$owner, $tenant, $workspace] = $this->branchlessWorkspace('restaurant');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.restaurant.entry', ['workspace' => $workspace->getKey()]))
            ->assertRedirect(route('workspaces.branches.index', ['workspace' => $workspace->getKey()]));
    }

    /**
     * @return array{0: User, 1: object, 2: object}
     */
    private function branchlessWorkspace(string $businessType): array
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
            ['name' => 'فضای کاری بدون شعبه'],
            [
                'name' => 'سازمان آزمایشی بدون شعبه',
                'business_type' => $businessType,
            ],
        );

        return [$owner, $tenant, $workspace];
    }
}
