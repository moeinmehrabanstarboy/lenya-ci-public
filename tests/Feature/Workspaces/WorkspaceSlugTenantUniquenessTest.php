<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkspaceSlugTenantUniquenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_slug_is_allowed_for_different_tenants(): void
    {
        [$ownerA, $tenantA] = $this->createGrowthTenant();
        $workspaceA = app(CreateBusinessWorkspace::class)->execute(
            $ownerA,
            ['name' => 'مرکز فروش مشترک'],
            ['name' => 'سازمان اول', 'business_type' => 'retail'],
        );

        [$ownerB, $tenantB] = $this->createGrowthTenant();
        $workspaceB = app(CreateBusinessWorkspace::class)->execute(
            $ownerB,
            ['name' => 'مرکز فروش مشترک'],
            ['name' => 'سازمان دوم', 'business_type' => 'retail'],
        );

        $this->assertSame($workspaceA->slug, $workspaceB->slug);
        $this->assertNotSame($workspaceA->tenant_id, $workspaceB->tenant_id);

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceA->getKey(),
            'tenant_id' => $tenantA->getKey(),
            'slug' => $workspaceA->slug,
        ]);
        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceB->getKey(),
            'tenant_id' => $tenantB->getKey(),
            'slug' => $workspaceB->slug,
        ]);
    }

    public function test_duplicate_slug_is_rejected_within_the_same_tenant(): void
    {
        [$owner, $tenant] = $this->createGrowthTenant();

        app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای تکراری'],
            ['name' => 'سازمان اول', 'business_type' => 'retail'],
        );

        try {
            app(CreateBusinessWorkspace::class)->execute(
                $owner,
                ['name' => 'فضای تکراری'],
                ['name' => 'سازمان دوم', 'business_type' => 'retail'],
            );

            $this->fail('A duplicate Workspace slug in the same Tenant must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
        }

        $this->assertSame(
            1,
            DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('type', 'business')
                ->count(),
        );
    }

    private function createGrowthTenant(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        return [$owner, $tenant];
    }
}
