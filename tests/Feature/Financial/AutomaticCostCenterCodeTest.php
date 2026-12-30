<?php

namespace Tests\Feature\Financial;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutomaticCostCenterCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_cost_center_codes_are_generated_and_client_supplied_codes_are_ignored(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری مراکز هزینه'],
            ['name' => 'سازمان مراکز هزینه', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مرکز هزینه',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.cost-centers.store', $workspace).'?return=payroll', [
                'name' => 'مرکز هزینه اول',
                'branch_id' => (string) $branch->getKey(),
                'code' => 'CLIENT-SUPPLIED-CODE',
            ])
            ->assertRedirect(route('workspaces.ledger.index', $workspace).'?return=payroll#cost-centers');

        $this->assertDatabaseHas('cost_centers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'مرکز هزینه اول',
            'code' => 'CC-01',
            'branch_id' => $branch->getKey(),
        ]);
        $this->assertDatabaseMissing('cost_centers', [
            'workspace_id' => $workspace->getKey(),
            'code' => 'CLIENT-SUPPLIED-CODE',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.cost-centers.store', $workspace), [
                'name' => 'مرکز هزینه دوم',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('cost_centers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'مرکز هزینه دوم',
            'code' => 'CC-02',
        ]);
    }
}
