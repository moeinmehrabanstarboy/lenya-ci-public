<?php

namespace Tests\Feature\Security;

use App\Models\Plan;
use App\Models\User;
use App\Services\IndustryPacks\InstallWorkspaceIndustryPack;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class WorkspaceProfileFamilyEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private function createProfileWorkspace(
        string $name,
        string $profile,
        array $organization,
    ): array {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growth->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => $name,
                'workspace_profile' => $profile,
            ],
            [
                'name' => $name.' سازمان',
                ...$organization,
            ],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    public function test_disabling_optional_branches_blocks_workspace_and_branch_scoped_routes(): void
    {
        [$owner, $tenant, $workspace] = $this->createProfileWorkspace(
            'فروشگاه بدون ماژول شعب',
            'commercial.retail',
            ['business_type' => 'retail'],
        );

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه باقی‌مانده',
            'code' => 'OPTIONAL-BRANCH',
            'is_main' => true,
            'status' => 'active',
        ]);

        app(InstallWorkspaceIndustryPack::class)->configure($workspace, $owner, []);

        $session = ['current_tenant_id' => $tenant->getKey()];

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('workspaces.branches.index', $workspace))
            ->assertForbidden();

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('workspaces.branch-reports.index', $workspace))
            ->assertForbidden();

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('branches.transfers.index', $branch))
            ->assertForbidden();

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('branches.members.index', $branch))
            ->assertForbidden();

        $this->actingAs($owner)
            ->withSession($session)
            ->put(route('branches.update', $branch), ['name' => 'نام غیرمجاز'])
            ->assertForbidden();

        $this->assertDatabaseHas('branches', [
            'id' => $branch->getKey(),
            'name' => 'شعبه باقی‌مانده',
        ]);
    }

    public function test_manufacturing_service_rejects_commercial_and_contracting_profiles(): void
    {
        [$retailOwner, $retailTenant, $retailWorkspace] = $this->createProfileWorkspace(
            'فروشگاه آزمایش',
            'commercial.retail',
            ['business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($retailTenant);

        try {
            app(ManufacturingService::class)->pageData(
                $retailWorkspace->getKey(),
                $retailOwner,
            );

            $this->fail('A retail workspace must not access the manufacturing service.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspaces', [
                'id' => $retailWorkspace->getKey(),
                'workspace_profile' => 'commercial.retail',
            ]);
        }

        [$contractorOwner, $contractorTenant, $contractorWorkspace] = $this->createProfileWorkspace(
            'شرکت پیمانکاری آزمایش',
            'contracting.company',
            ['contracting_type' => 'company'],
        );

        app(CurrentTenant::class)->set($contractorTenant);

        try {
            app(ManufacturingService::class)->pageData(
                $contractorWorkspace->getKey(),
                $contractorOwner,
            );

            $this->fail('A contracting workspace must not access the manufacturing service.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspaces', [
                'id' => $contractorWorkspace->getKey(),
                'workspace_profile' => 'contracting.company',
            ]);
        }
    }

    public function test_project_service_rejects_commercial_and_industrial_profiles(): void
    {
        [$retailOwner, $retailTenant, $retailWorkspace] = $this->createProfileWorkspace(
            'کافه آزمایش',
            'commercial.cafe',
            ['business_type' => 'cafe'],
        );

        app(CurrentTenant::class)->set($retailTenant);

        try {
            app(ProjectAccountingService::class)->pageData(
                $retailWorkspace->getKey(),
                $retailOwner,
            );

            $this->fail('A commercial workspace must not access project accounting.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspaces', [
                'id' => $retailWorkspace->getKey(),
                'workspace_profile' => 'commercial.cafe',
            ]);
        }

        [$industrialOwner, $industrialTenant, $industrialWorkspace] = $this->createProfileWorkspace(
            'کارخانه آزمایش',
            'industrial.factory',
            ['industry_type' => 'factory'],
        );

        app(CurrentTenant::class)->set($industrialTenant);

        try {
            app(ProjectAccountingService::class)->pageData(
                $industrialWorkspace->getKey(),
                $industrialOwner,
            );

            $this->fail('An industrial workspace must not access project accounting.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspaces', [
                'id' => $industrialWorkspace->getKey(),
                'workspace_profile' => 'industrial.factory',
            ]);
        }
    }

    public function test_contracting_workspace_can_open_and_manage_party_directory_without_access_to_inventory_routes(): void
    {
        [$owner, $tenant, $workspace] = $this->createProfileWorkspace(
            'دفتر طرف‌حساب پیمانکاری',
            'contracting.company',
            ['contracting_type' => 'company'],
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get('/workspaces/'.$workspace->getKey().'/operations/parties')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('workspaces/operations/parties/index')
                ->where('section', 'parties')
                ->where('canManage', true)
                ->has('records.parties.data', 0)
                ->missing('records.products')
                ->missing('records.warehouses')
                ->missing('records.accounts'));

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post('/workspaces/'.$workspace->getKey().'/operations/parties', [
                'name' => 'کارفرمای پروژه آزمایشی',
                'type' => 'customer',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'کارفرمای پروژه آزمایشی',
            'type' => 'customer',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get('/workspaces/'.$workspace->getKey().'/operations/inventory')
            ->assertForbidden();
    }

    public function test_module_routes_reject_workspace_families_that_do_not_support_them(): void
    {
        [$owner, $tenant, $retailWorkspace] = $this->createProfileWorkspace(
            'فروشگاه بدون تولید',
            'commercial.retail',
            ['business_type' => 'retail'],
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get('/workspaces/'.$retailWorkspace->getKey().'/manufacturing')
            ->assertForbidden();

        [$industrialOwner, $industrialTenant, $industrialWorkspace] = $this->createProfileWorkspace(
            'کارخانه بدون پروژه پیمانکاری',
            'industrial.factory',
            ['industry_type' => 'factory'],
        );

        $this->actingAs($industrialOwner)
            ->withSession(['current_tenant_id' => $industrialTenant->getKey()])
            ->get('/workspaces/'.$industrialWorkspace->getKey().'/projects')
            ->assertForbidden();
    }

    public function test_loyalty_and_api_token_routes_reject_plans_without_operations_module_entitlement(): void
    {
        [$owner, $tenant, $workspace] = $this->createProfileWorkspace(
            'فروشگاه بدون ماژول عملیات',
            'commercial.retail',
            ['business_type' => 'retail'],
        );

        $restrictedPlan = Plan::query()->create([
            'code' => 'test-without-operations-module',
            'name' => 'پلن بدون ماژول عملیات',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 99,
        ]);
        $restrictedPlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['store', 'finance', 'inventory']],
            ],
        ]);

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $restrictedPlan->getKey(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.loyalty.index', $workspace))
            ->assertForbidden();

        foreach ([
            'workspaces.api-tokens.index',
            'workspaces.sms.index',
            'workspaces.webhooks.index',
        ] as $routeName) {
            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->get(route($routeName, $workspace))
                ->assertForbidden();
        }
    }

    public function test_finance_workspace_routes_reject_plans_without_finance_module_entitlement(): void
    {
        [$owner, $tenant, $workspace] = $this->createProfileWorkspace(
            'فروشگاه بدون ماژول مالی',
            'commercial.retail',
            ['business_type' => 'retail'],
        );

        $restrictedPlan = Plan::query()->create([
            'code' => 'test-without-finance-module',
            'name' => 'پلن بدون ماژول مالی',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 99,
        ]);
        $restrictedPlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['store', 'operations', 'inventory']],
            ],
        ]);

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $restrictedPlan->getKey(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.financial-accounts.index', $workspace))
            ->assertForbidden();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.store.purchase-payments.index', $workspace))
            ->assertForbidden();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.index', $workspace))
            ->assertForbidden();
    }
}
