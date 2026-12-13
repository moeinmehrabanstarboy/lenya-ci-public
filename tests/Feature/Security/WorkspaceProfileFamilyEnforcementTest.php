<?php

namespace Tests\Feature\Security;

use App\Models\Plan;
use App\Models\User;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
