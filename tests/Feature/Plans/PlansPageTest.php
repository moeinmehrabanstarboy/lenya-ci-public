<?php

namespace Tests\Feature\Plans;

use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlansPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_view_plan_comparison(): void
    {
        $this->get(route('plans.index'))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_compare_all_active_plans(): void
    {
        $user = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->get(route('plans.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('plans/index')
                ->where('currentPlanCode', 'personal')
                ->where('tenancy.subscription.businessWorkspace.canCreate', false)
                ->has('plans', 3)
                ->where('plans.0.code', 'personal')
                ->where('plans.1.code', 'business')
                ->where('plans.2.code', 'growth')
                ->where('plans.0.businessWorkspaceMode', 'none')
                ->where('plans.1.businessWorkspaceLimit', 1)
                ->where('plans.2.businessWorkspaceMode', 'multi')
                ->where('plans.0.memberLimit', null)
                ->where('plans.0.branchLimit', null)
                ->where('plans.1.memberLimit', 10)
                ->where('plans.1.branchLimit', 3)
                ->where('plans.2.memberLimit', 1000)
                ->where('plans.2.branchLimit', 10)
            );
    }
}
