<?php

namespace Tests\Feature\Growth;

use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GrowthPlanCatalogAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_configuration_requires_the_platform_admin_allowlist(): void
    {
        $user = User::factory()->create();
        $plan = Plan::query()->where('code', 'enterprise')->firstOrFail();
        config(['growth.platform_admin_ids' => []]);

        $this->actingAs($user)
            ->get(route('admin.growth.plans.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->patch(route('admin.growth.plans.update', $plan), [
                'business_workspace_limit' => 25,
                'workspace_members_limit' => null,
                'workspace_branches_limit' => null,
                'modules' => ['operations', 'finance'],
            ])
            ->assertForbidden();
    }

    public function test_allowlisted_platform_admin_can_configure_finite_capacity_optional_quotas_and_modules(): void
    {
        $admin = User::factory()->create();
        $plan = Plan::query()->where('code', 'enterprise')->firstOrFail();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        $this->actingAs($admin)
            ->get(route('admin.growth.plans.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/growth/plans/index')
                ->where('plans.3.code', 'enterprise')
                ->where('plans.3.businessWorkspaceLimit', null)
                ->where('plans.3.isPublished', false)
            );

        $this->actingAs($admin)
            ->patch(route('admin.growth.plans.update', $plan), [
                'business_workspace_limit' => 25,
                'workspace_members_limit' => 80,
                'workspace_branches_limit' => 12,
                'modules' => ['operations', 'manufacturing', 'inventory', 'finance'],
            ])
            ->assertRedirect();

        $workspaceLimit = PlanEntitlement::query()
            ->where('plan_id', $plan->getKey())
            ->where('feature_key', 'business_workspaces')
            ->firstOrFail()
            ->value;
        $moduleValue = PlanEntitlement::query()
            ->where('plan_id', $plan->getKey())
            ->where('feature_key', 'workspace_modules')
            ->firstOrFail()
            ->value;

        $this->assertSame(['limit' => 25], $workspaceLimit);
        $this->assertSame([
            'modules' => ['operations', 'manufacturing', 'inventory', 'finance'],
        ], $moduleValue);
        $this->assertDatabaseHas('plan_quotas', [
            'plan_id' => $plan->getKey(),
            'quota_key' => 'workspace_members',
            'quota_limit' => 80,
        ]);
        $this->assertDatabaseHas('plan_quotas', [
            'plan_id' => $plan->getKey(),
            'quota_key' => 'workspace_branches',
            'quota_limit' => 12,
        ]);
        $this->assertFalse($plan->fresh()->is_published);
        $this->assertNull($plan->fresh()->price_amount);
    }

    public function test_plan_with_an_active_subscriber_cannot_be_reconfigured(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'start')->firstOrFail();
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        DB::table('subscriptions')
            ->where('tenant_id', $tenant->getKey())
            ->update([
                'plan_id' => $plan->getKey(),
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => null,
            ]);

        $this->actingAs($admin)
            ->from(route('admin.growth.plans.index'))
            ->patch(route('admin.growth.plans.update', $plan), [
                'business_workspace_limit' => 5,
                'workspace_members_limit' => null,
                'workspace_branches_limit' => null,
                'modules' => ['operations', 'finance'],
            ])
            ->assertRedirect(route('admin.growth.plans.index'))
            ->assertSessionHasErrors('plan');

        $currentValue = PlanEntitlement::query()
            ->where('plan_id', $plan->getKey())
            ->where('feature_key', 'business_workspaces')
            ->firstOrFail()
            ->value;

        $this->assertSame(['limit' => 1], $currentValue);
    }

    public function test_unconfigured_optional_quotas_can_be_kept_unset(): void
    {
        $admin = User::factory()->create();
        $plan = Plan::query()->where('code', 'start')->firstOrFail();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        $this->actingAs($admin)
            ->patch(route('admin.growth.plans.update', $plan), [
                'business_workspace_limit' => 2,
                'workspace_members_limit' => null,
                'workspace_branches_limit' => '',
                'modules' => ['operations', 'store', 'finance'],
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('plan_quotas', [
            'plan_id' => $plan->getKey(),
            'quota_key' => 'workspace_members',
        ]);
        $this->assertDatabaseMissing('plan_quotas', [
            'plan_id' => $plan->getKey(),
            'quota_key' => 'workspace_branches',
        ]);
    }


    public function test_plan_with_an_uncertain_payment_cannot_be_reconfigured(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'start')->firstOrFail();
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        $payment = [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => null,
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_checkout_id' => 'fakap-uncertain-payment-test',
            'provider_payment_id' => null,
            'provider_subscription_id' => null,
            'billing_period_key' => 'fakap-uncertain-payment-'.now()->format('YmdHis'),
            'billing_attempt' => 1,
            'status' => 'gateway_unknown',
            'amount' => 120000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('payments')->insert(
            array_intersect_key($payment, array_flip(Schema::getColumnListing('payments'))),
        );

        $this->actingAs($admin)
            ->from(route('admin.growth.plans.index'))
            ->patch(route('admin.growth.plans.update', $plan), [
                'business_workspace_limit' => 5,
                'workspace_members_limit' => null,
                'workspace_branches_limit' => null,
                'modules' => ['operations', 'finance'],
            ])
            ->assertRedirect(route('admin.growth.plans.index'))
            ->assertSessionHasErrors('plan');

        $this->assertSame(
            ['limit' => 1],
            PlanEntitlement::query()
                ->where('plan_id', $plan->getKey())
                ->where('feature_key', 'business_workspaces')
                ->firstOrFail()
                ->value,
        );
    }


    public function test_plan_configuration_rejects_zero_capacity_and_unknown_modules(): void
    {
        $admin = User::factory()->create();
        $plan = Plan::query()->where('code', 'start')->firstOrFail();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        $this->actingAs($admin)
            ->from(route('admin.growth.plans.index'))
            ->patch(route('admin.growth.plans.update', $plan), [
                'business_workspace_limit' => 0,
                'workspace_members_limit' => null,
                'workspace_branches_limit' => null,
                'modules' => ['operations', 'finance'],
            ])
            ->assertRedirect(route('admin.growth.plans.index'))
            ->assertSessionHasErrors('business_workspace_limit');

        $this->actingAs($admin)
            ->from(route('admin.growth.plans.index'))
            ->patch(route('admin.growth.plans.update', $plan), [
                'business_workspace_limit' => 2,
                'workspace_members_limit' => null,
                'workspace_branches_limit' => null,
                'modules' => ['operations', 'not-a-real-module'],
            ])
            ->assertRedirect(route('admin.growth.plans.index'))
            ->assertSessionHasErrors('modules.1');

        $this->assertSame(
            ['limit' => 1],
            PlanEntitlement::query()
                ->where('plan_id', $plan->getKey())
                ->where('feature_key', 'business_workspaces')
                ->firstOrFail()
                ->value,
        );
    }

    public function test_personal_and_historical_legacy_plans_are_not_mutable_from_the_new_catalog(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);
        $legacyPlan = Plan::query()->where('code', 'business')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.growth.plans.update', $legacyPlan), [
                'business_workspace_limit' => 2,
                'workspace_members_limit' => null,
                'workspace_branches_limit' => null,
                'modules' => ['operations', 'finance'],
            ])
            ->assertNotFound();
    }
}
