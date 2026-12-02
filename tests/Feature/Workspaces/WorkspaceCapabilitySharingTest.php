<?php

namespace Tests\Feature\Workspaces;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class WorkspaceCapabilitySharingTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_workspace_capabilities_follow_active_role_permissions(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $ownerCapabilities = $this->capabilitiesFor($owner, $tenant, $workspace);

        $this->assertTrue($ownerCapabilities['canManageWorkspaceSettings']);
        $this->assertTrue($ownerCapabilities['canManageBranches']);
        $this->assertTrue($ownerCapabilities['canManageMembers']);
        $this->assertTrue($ownerCapabilities['canManageFinancialAccounts']);
        $this->assertTrue($ownerCapabilities['canReadOperations']);
        $this->assertTrue($ownerCapabilities['canWriteOperations']);
        $this->assertTrue($ownerCapabilities['canReadStore']);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $managerCapabilities = $this->capabilitiesFor($manager, $tenant, $workspace);

        $this->assertFalse($managerCapabilities['canManageWorkspaceSettings']);
        $this->assertFalse($managerCapabilities['canManageBranches']);
        $this->assertFalse($managerCapabilities['canManageMembers']);
        $this->assertTrue($managerCapabilities['canManageFinancialAccounts']);
        $this->assertTrue($managerCapabilities['canReadOperations']);
        $this->assertTrue($managerCapabilities['canWriteOperations']);
        $this->assertTrue($managerCapabilities['canReadStore']);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $memberCapabilities = $this->capabilitiesFor($member, $tenant, $workspace);

        $this->assertFalse($memberCapabilities['canManageWorkspaceSettings']);
        $this->assertFalse($memberCapabilities['canManageBranches']);
        $this->assertFalse($memberCapabilities['canManageMembers']);
        $this->assertFalse($memberCapabilities['canManageFinancialAccounts']);
        $this->assertTrue($memberCapabilities['canReadOperations']);
        $this->assertFalse($memberCapabilities['canWriteOperations']);
        $this->assertTrue($memberCapabilities['canReadStore']);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createBusinessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری قابلیت‌ها'],
            [
                'name' => 'فروشگاه قابلیت‌ها',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $tenant, $workspace];
    }

    /**
     * @return array<string, mixed>
     */
    private function capabilitiesFor(User $user, Tenant $tenant, Workspace $workspace): array
    {
        app(CurrentTenant::class)->set($tenant);

        $request = Request::create('/dashboard');
        $request->setUserResolver(fn () => $user);
        $request->setLaravelSession(app('session')->driver());

        $shared = app(HandleInertiaRequests::class)->share($request);
        $workspaceData = collect($shared['tenancy']['workspaces'])
            ->firstWhere('id', $workspace->getKey());

        $this->assertIsArray($workspaceData);

        return $workspaceData;
    }
}
