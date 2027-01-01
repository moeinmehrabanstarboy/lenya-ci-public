<?php

namespace Tests\Feature\Growth;

use App\Http\Controllers\Growth\GrowthPlanCatalogController;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\User;
use App\Services\Storage\TenantStorageQuotaService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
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
                ->where('plans.3.storageLimitBytes', null)
                ->where('plans.3.storageQuotaLocked', false)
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

    public function test_platform_admin_can_configure_plan_prices_provider_prices_and_publication_without_enabling_a_gateway(): void
    {
        $admin = User::factory()->create();
        $plan = Plan::query()->where('code', 'start')->firstOrFail();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        $this->actingAs($admin)
            ->get(route('admin.growth.plans.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/growth/plans/index')
                ->where('plans.0.monthlyPriceAmount', 3_190_000)
                ->where('plans.0.yearlyPriceAmount', 33_000_000)
                ->where('plans.0.priceCurrency', 'IRR')
                ->where('plans.0.isPublished', true)
            );

        $this->actingAs($admin)
            ->patch(route('admin.growth.plans.commercial.update', $plan), [
                'monthly_price_amount' => 1_500_000,
                'yearly_price_amount' => 15_000_000,
                'price_currency' => 'IRR',
                'stripe_monthly_price_id' => 'price_test_start_month',
                'stripe_yearly_price_id' => 'price_test_start_year',
                'tax_inclusive' => true,
                'is_active' => true,
                'is_published' => true,
            ])
            ->assertRedirect();

        $plan->refresh();

        $this->assertSame(1_500_000, $plan->price_amount);
        $this->assertSame(15_000_000, $plan->yearly_price_amount);
        $this->assertSame('IRR', $plan->price_currency);
        $this->assertSame('price_test_start_month', $plan->stripe_price_id);
        $this->assertSame('price_test_start_year', $plan->stripe_yearly_price_id);
        $this->assertTrue($plan->tax_inclusive);
        $this->assertTrue($plan->is_active);
        $this->assertTrue($plan->is_published);
        $this->assertFalse((bool) config('services.vandar.checkout_enabled'));
        $this->assertFalse((bool) config('services.stripe.checkout_enabled'));
    }

    public function test_plan_prices_cannot_be_changed_while_an_active_subscription_exists(): void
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
            ->patch(route('admin.growth.plans.commercial.update', $plan), [
                'monthly_price_amount' => 1_500_000,
                'yearly_price_amount' => 15_000_000,
                'price_currency' => 'IRR',
                'stripe_monthly_price_id' => null,
                'stripe_yearly_price_id' => null,
                'tax_inclusive' => false,
                'is_active' => true,
                'is_published' => true,
            ])
            ->assertRedirect(route('admin.growth.plans.index'))
            ->assertSessionHasErrors('commercial');

        $this->assertSame(3_190_000, $plan->fresh()->price_amount);
    }

    public function test_admin_can_unpublish_a_plan_with_active_subscribers_without_changing_their_billing_terms(): void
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
            ->patch(route('admin.growth.plans.commercial.update', $plan), [
                'monthly_price_amount' => 3_190_000,
                'yearly_price_amount' => 33_000_000,
                'price_currency' => 'IRR',
                'stripe_monthly_price_id' => null,
                'stripe_yearly_price_id' => null,
                'tax_inclusive' => false,
                'is_active' => false,
                'is_published' => false,
            ])
            ->assertRedirect();

        $this->assertFalse($plan->fresh()->is_active);
        $this->assertFalse($plan->fresh()->is_published);
        $this->assertDatabaseHas('subscriptions', [
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'status' => 'active',
        ]);
    }

    public function test_database_rejects_direct_price_changes_for_plans_with_active_subscribers(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'start')->firstOrFail();

        DB::table('subscriptions')
            ->where('tenant_id', $tenant->getKey())
            ->update([
                'plan_id' => $plan->getKey(),
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => null,
            ]);

        try {
            DB::table('plans')
                ->where('id', $plan->getKey())
                ->update(['price_amount' => 2_000_000]);

            $this->fail('The database must reject billing-term changes for active plans.');
        } catch (QueryException) {
            $this->assertSame(3_190_000, $plan->fresh()->price_amount);
        }
    }

    public function test_commercial_configuration_rejects_inactive_published_plans_and_invalid_rial_prices(): void
    {
        $admin = User::factory()->create();
        $plan = Plan::query()->where('code', 'start')->firstOrFail();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        $this->actingAs($admin)
            ->from(route('admin.growth.plans.index'))
            ->patch(route('admin.growth.plans.commercial.update', $plan), [
                'monthly_price_amount' => 999,
                'yearly_price_amount' => 15_000_000,
                'price_currency' => 'IRR',
                'stripe_monthly_price_id' => null,
                'stripe_yearly_price_id' => null,
                'tax_inclusive' => false,
                'is_active' => true,
                'is_published' => true,
            ])
            ->assertRedirect(route('admin.growth.plans.index'))
            ->assertSessionHasErrors('monthly_price_amount');

        $this->actingAs($admin)
            ->from(route('admin.growth.plans.index'))
            ->patch(route('admin.growth.plans.commercial.update', $plan), [
                'monthly_price_amount' => 1_500_000,
                'yearly_price_amount' => 15_000_000,
                'price_currency' => 'IRR',
                'stripe_monthly_price_id' => null,
                'stripe_yearly_price_id' => null,
                'tax_inclusive' => false,
                'is_active' => false,
                'is_published' => true,
            ])
            ->assertRedirect(route('admin.growth.plans.index'))
            ->assertSessionHasErrors('is_published');

        $this->assertSame(3_190_000, $plan->fresh()->price_amount);
    }

    public function test_enterprise_cannot_be_published_until_price_capacity_and_modules_are_configured(): void
    {
        $admin = User::factory()->create();
        $plan = Plan::query()->where('code', 'enterprise')->firstOrFail();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        $this->actingAs($admin)
            ->from(route('admin.growth.plans.index'))
            ->patch(route('admin.growth.plans.commercial.update', $plan), [
                'monthly_price_amount' => 25_000_000,
                'yearly_price_amount' => 250_000_000,
                'price_currency' => 'IRR',
                'stripe_monthly_price_id' => null,
                'stripe_yearly_price_id' => null,
                'tax_inclusive' => false,
                'is_active' => true,
                'is_published' => true,
            ])
            ->assertRedirect(route('admin.growth.plans.index'))
            ->assertSessionHasErrors('is_published');

        $this->assertFalse($plan->fresh()->is_published);
        $this->assertNull($plan->fresh()->price_amount);

        $this->actingAs($admin)
            ->patch(route('admin.growth.plans.update', $plan), [
                'business_workspace_limit' => 25,
                'workspace_members_limit' => 100,
                'workspace_branches_limit' => 10,
                'modules' => ['operations', 'finance', 'reports'],
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->patch(route('admin.growth.plans.commercial.update', $plan), [
                'monthly_price_amount' => 25_000_000,
                'yearly_price_amount' => 250_000_000,
                'price_currency' => 'IRR',
                'stripe_monthly_price_id' => null,
                'stripe_yearly_price_id' => null,
                'tax_inclusive' => false,
                'is_active' => true,
                'is_published' => true,
            ])
            ->assertRedirect();

        $this->assertTrue($plan->fresh()->is_published);
        $this->assertSame(25_000_000, $plan->fresh()->price_amount);
        $this->assertSame(250_000_000, $plan->fresh()->yearly_price_amount);
        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->getKey(),
            'feature_key' => 'business_workspaces',
        ]);
    }

    public function test_plan_publication_revalidates_current_locked_state_when_route_model_is_stale(): void
    {
        $admin = User::factory()->create();
        $plan = Plan::query()->where('code', 'start')->firstOrFail();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        // Simulate a route-bound model loaded before a concurrent unpublish.
        DB::table('plans')
            ->where('id', $plan->getKey())
            ->update(['is_published' => true]);
        $stalePlan = Plan::query()->findOrFail($plan->getKey());

        DB::table('plans')
            ->where('id', $plan->getKey())
            ->update(['is_published' => false]);
        DB::table('plan_entitlements')
            ->where('plan_id', $plan->getKey())
            ->whereIn('feature_key', ['business_workspaces', 'workspace_modules'])
            ->delete();

        $request = Request::create('/admin/growth/plans/'.$plan->getKey().'/commercial', 'PATCH', [
            'monthly_price_amount' => 1_500_000,
            'yearly_price_amount' => 15_000_000,
            'price_currency' => 'IRR',
            'stripe_monthly_price_id' => null,
            'stripe_yearly_price_id' => null,
            'tax_inclusive' => false,
            'is_active' => true,
            'is_published' => true,
        ]);
        $request->setUserResolver(static fn () => $admin);

        try {
            app(GrowthPlanCatalogController::class)->updateCommercial($request, $stalePlan);
            $this->fail('A stale published model must not bypass readiness checks after the database plan was unpublished.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('is_published', $exception->errors());
        }

        $this->assertFalse($plan->fresh()->is_published);
        $this->assertSame(3_190_000, $plan->fresh()->price_amount);
        $this->assertDatabaseMissing('plan_entitlements', [
            'plan_id' => $plan->getKey(),
            'feature_key' => 'business_workspaces',
        ]);
    }

    public function test_enterprise_storage_can_be_assigned_once_for_an_active_contract_and_then_is_locked(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'enterprise')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $plan->getKey(),
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => null,
        ]);

        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        $this->actingAs($admin)
            ->from(route('admin.growth.plans.index'))
            ->patch(route('admin.growth.plans.storage', $plan), [
                'storage_quota_mb' => 5120,
            ])
            ->assertRedirect(route('admin.growth.plans.index'));

        $this->assertDatabaseHas('plan_storage_quotas', [
            'plan_id' => $plan->getKey(),
            'quota_bytes' => 5 * 1024 * 1024 * 1024,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.growth.plans.index'))
            ->patch(route('admin.growth.plans.storage', $plan), [
                'storage_quota_mb' => 6144,
            ])
            ->assertRedirect(route('admin.growth.plans.index'))
            ->assertSessionHasErrors('storage_quota_mb');

        try {
            DB::table('plan_storage_quotas')
                ->where('plan_id', $plan->getKey())
                ->update(['quota_bytes' => 6 * 1024 * 1024 * 1024]);

            $this->fail('The database trigger must freeze Enterprise capacity after its first active assignment.');
        } catch (QueryException) {
            $this->assertSame(
                5 * 1024 * 1024 * 1024,
                (int) DB::table('plan_storage_quotas')
                    ->where('plan_id', $plan->getKey())
                    ->value('quota_bytes'),
            );
        }
    }

    public function test_enterprise_storage_quota_can_be_customized_per_active_tenant_and_is_frozen_after_assignment(): void
    {
        $ownerOne = User::factory()->create();
        $tenantOne = app(ProvisionPersonalTenant::class)->execute($ownerOne);
        $ownerTwo = User::factory()->create();
        $tenantTwo = app(ProvisionPersonalTenant::class)->execute($ownerTwo);
        $enterprise = Plan::query()->where('code', 'enterprise')->firstOrFail();

        foreach ([$tenantOne, $tenantTwo] as $tenant) {
            // Provisioning the next personal tenant changes the active-tenant
            // context; use the explicit tenant id rather than its scoped relation.
            DB::table('subscriptions')
                ->where('tenant_id', $tenant->getKey())
                ->update([
                    'plan_id' => $enterprise->getKey(),
                    'status' => 'active',
                    'starts_at' => now(),
                    'ends_at' => null,
                ]);
        }

        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        $this->actingAs($admin)
            ->patch(route('admin.growth.plans.tenants.storage', $tenantOne), [
                'storage_quota_mb' => 5120,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->patch(route('admin.growth.plans.tenants.storage', $tenantTwo), [
                'storage_quota_mb' => 10240,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tenant_storage_quotas', [
            'tenant_id' => $tenantOne->getKey(),
            'quota_bytes' => 5 * 1024 * 1024 * 1024,
        ]);
        $this->assertDatabaseHas('tenant_storage_quotas', [
            'tenant_id' => $tenantTwo->getKey(),
            'quota_bytes' => 10 * 1024 * 1024 * 1024,
        ]);

        $this->assertSame(
            5 * 1024 * 1024 * 1024,
            app(TenantStorageQuotaService::class)
                ->snapshot((int) $tenantOne->getKey())['limitBytes'],
        );
        $this->assertSame(
            10 * 1024 * 1024 * 1024,
            app(TenantStorageQuotaService::class)
                ->snapshot((int) $tenantTwo->getKey())['limitBytes'],
        );

        try {
            DB::table('tenant_storage_quotas')
                ->where('tenant_id', $tenantOne->getKey())
                ->update(['quota_bytes' => 6 * 1024 * 1024 * 1024]);

            $this->fail('The database trigger must freeze an assigned Enterprise tenant quota while its contract is active.');
        } catch (QueryException) {
            $this->assertSame(
                5 * 1024 * 1024 * 1024,
                (int) DB::table('tenant_storage_quotas')
                    ->where('tenant_id', $tenantOne->getKey())
                    ->value('quota_bytes'),
            );
        }

        $this->actingAs($admin)
            ->get(route('admin.growth.plans.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('enterpriseTenants.0.storageLimitBytes', 5 * 1024 * 1024 * 1024)
                ->where('enterpriseTenants.0.hasCustomQuota', true)
                ->where('enterpriseTenants.1.storageLimitBytes', 10 * 1024 * 1024 * 1024)
                ->where('enterpriseTenants.1.hasCustomQuota', true)
            );
    }

    public function test_price_changes_are_blocked_by_unresolved_payments_in_controller_model_and_database(): void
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
            'provider_checkout_id' => 'fakap-price-lock-'.now()->format('YmdHis'),
            'provider_payment_id' => null,
            'provider_subscription_id' => null,
            'billing_period_key' => 'fakap-price-lock-period-'.now()->format('YmdHis'),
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
            ->patch(route('admin.growth.plans.commercial.update', $plan), [
                'monthly_price_amount' => 1_500_000,
                'yearly_price_amount' => 15_000_000,
                'price_currency' => 'IRR',
                'stripe_monthly_price_id' => null,
                'stripe_yearly_price_id' => null,
                'tax_inclusive' => false,
                'is_active' => true,
                'is_published' => true,
            ])
            ->assertRedirect(route('admin.growth.plans.index'))
            ->assertSessionHasErrors('commercial');

        try {
            $plan->forceFill(['price_amount' => 2_000_000])->save();
            $this->fail('The Eloquent model must reject billing changes while a payment is unresolved.');
        } catch (ValidationException) {
            $this->assertSame(3_190_000, $plan->fresh()->price_amount);
        }

        try {
            DB::table('plans')
                ->where('id', $plan->getKey())
                ->update(['price_amount' => 2_000_000]);

            $this->fail('The database trigger must reject billing changes while a payment is unresolved.');
        } catch (QueryException) {
            $this->assertSame(3_190_000, $plan->fresh()->price_amount);
        }
    }
}
