<?php

namespace Tests\Feature\Plans;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicPlansPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_public_subscription_prices_and_plan_capacities(): void
    {
        $this->get(route('pricing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('plans/public')
                ->where('isAuthenticated', false)
                ->where('canRegister', true)
                ->has('plans', 5)
                ->where('plans.0.code', 'personal')
                ->where('plans.1.code', 'start')
                ->where('plans.1.monthlyPriceAmount', 3_190_000)
                ->where('plans.1.yearlyPriceAmount', 33_000_000)
                ->where('plans.1.businessWorkspaceLimit', 1)
                ->where('plans.1.memberLimit', 3)
                ->where('plans.1.branchLimit', 3)
                ->where('plans.2.code', 'growth_3')
                ->where('plans.2.monthlyPriceAmount', 5_900_000)
                ->where('plans.2.yearlyPriceAmount', 54_000_000)
                ->where('plans.2.businessWorkspaceLimit', 3)
                ->where('plans.2.memberLimit', 10)
                ->where('plans.2.branchLimit', 5)
                ->where('plans.3.code', 'professional')
                ->where('plans.3.monthlyPriceAmount', 7_800_000)
                ->where('plans.3.yearlyPriceAmount', 78_000_000)
                ->where('plans.3.businessWorkspaceLimit', 5)
                ->where('plans.3.memberLimit', 30)
                ->where('plans.3.branchLimit', 5)
                ->where('plans.4.code', 'enterprise')
                ->where('plans.4.monthlyPriceAmount', null)
                ->where('plans.4.yearlyPriceAmount', null)
                ->has('plans.1.workspaceModules', 13)
                ->has('plans.2.workspaceModules', 13)
                ->has('plans.3.workspaceModules', 13)
            );
    }
}
