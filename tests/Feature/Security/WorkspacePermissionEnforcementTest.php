<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Restaurant\RestaurantService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class WorkspacePermissionEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_active_workspace_role_cannot_read_shared_operations(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('retail');
        $unknownRoleUser = $this->attachUnknownWorkspaceRole($tenant, $workspace);

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);

        app(SharedOperationsService::class)->pageData(
            $workspace->getKey(),
            $unknownRoleUser,
            'parties',
        );
    }

    public function test_unknown_active_workspace_role_cannot_read_restaurant_data(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('restaurant');
        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه اصلی',
                'code' => 'MAIN',
                'status' => 'active',
            ],
        );
        $unknownRoleUser = $this->attachUnknownWorkspaceRole($tenant, $workspace);

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);

        app(RestaurantService::class)->pageData(
            $workspace->getKey(),
            $branch->getKey(),
            $unknownRoleUser,
        );
    }

    public function test_unknown_active_workspace_role_is_not_shared_as_a_module_read_capability(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('retail');
        $unknownRoleUser = $this->attachUnknownWorkspaceRole($tenant, $workspace);

        app(CurrentTenant::class)->set($tenant);

        $request = Request::create('/dashboard');
        $request->setUserResolver(fn () => $unknownRoleUser);

        $shared = app(HandleInertiaRequests::class)->share($request);
        $workspaceData = collect($shared['tenancy']['workspaces'])
            ->firstWhere('id', $workspace->getKey());

        $this->assertIsArray($workspaceData);
        $this->assertFalse($workspaceData['canReadOperations']);
        $this->assertFalse($workspaceData['canReadStore']);
        $this->assertFalse($workspaceData['canViewFinancialAccounts']);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createBusinessWorkspace(string $businessType): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای مجوزسنجی'],
            [
                'name' => 'سازمان مجوزسنجی',
                'business_type' => $businessType,
            ],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function attachUnknownWorkspaceRole(
        Tenant $tenant,
        Workspace $workspace,
    ): User {
        $user = User::factory()->create();

        $tenant->users()->attach($user->getKey(), [
            'role' => 'member',
        ]);

        $workspace->users()->attach($user->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'custom',
            'status' => 'active',
        ]);

        return $user;
    }
}
