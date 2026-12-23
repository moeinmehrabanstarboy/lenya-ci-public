<?php

namespace Tests\Feature\Tenancy;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\Workspaces\RespondToWorkspaceOwnershipTransfer;
use App\Services\Workspaces\TransferWorkspaceOwnership;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceCapabilitiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_owner_receives_only_capabilities_allowed_by_the_active_workspace_context(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.workspaces.1.id', $workspace->getKey())
                ->where('tenancy.workspaces.1.role', 'owner')
                ->where('tenancy.workspaces.1.canViewWorkspaceSettings', true)
                ->where('tenancy.workspaces.1.canViewBranches', true)
                ->where('tenancy.workspaces.1.canViewMembers', true)
                ->where('tenancy.workspaces.1.canViewFinancialAccounts', true)
                ->where('tenancy.workspaces.1.canManageWorkspaceSettings', true)
                ->where('tenancy.workspaces.1.canManageBranches', true)
                ->where('tenancy.workspaces.1.canManageMembers', true)
                ->where('tenancy.workspaces.1.canInviteMembers', true)
                ->where('tenancy.workspaces.1.canManageFinancialAccounts', true)
                ->where('tenancy.workspaces.1.canReadOperations', true)
                ->where('tenancy.workspaces.1.canWriteOperations', true)
                ->where('tenancy.workspaces.1.isReadOnly', false));
    }

    public function test_manager_and_member_receive_distinct_finance_and_operations_capabilities(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $manager = User::factory()->create();
        $member = User::factory()->create();

        foreach ([$manager, $member] as $user) {
            $tenant->users()->attach($user->getKey(), ['role' => 'member']);
        }

        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.workspaces.0.role', 'manager')
                ->where('tenancy.workspaces.0.canViewWorkspaceSettings', false)
                ->where('tenancy.workspaces.0.canManageFinancialAccounts', true)
                ->where('tenancy.workspaces.0.canReadOperations', true)
                ->where('tenancy.workspaces.0.canWriteOperations', true));

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.workspaces.0.role', 'member')
                ->where('tenancy.workspaces.0.canViewWorkspaceSettings', false)
                ->where('tenancy.workspaces.0.canViewFinancialAccounts', false)
                ->where('tenancy.workspaces.0.canManageFinancialAccounts', false)
                ->where('tenancy.workspaces.0.canReadOperations', true)
                ->where('tenancy.workspaces.0.canWriteOperations', false));
    }

    public function test_read_only_business_workspace_retains_read_capabilities_but_loses_write_capabilities(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $plan = Plan::query()->create([
            'code' => 'test-read-only',
            'name' => 'پلن فقط‌خواندنی',
            'tagline' => 'Test-only read-only plan',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 99,
        ]);
        $plan->entitlements()->create([
            'feature_key' => 'business_workspaces',
            'value' => ['limit' => 0],
        ]);
        $plan->entitlements()->create([
            'feature_key' => 'personal_finance',
            'value' => ['enabled' => true],
        ]);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $plan->getKey(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.workspaces.1.id', $workspace->getKey())
                ->where('tenancy.workspaces.1.isReadOnly', true)
                ->where('tenancy.workspaces.1.canViewWorkspaceSettings', true)
                ->where('tenancy.workspaces.1.canManageWorkspaceSettings', false)
                ->where('tenancy.workspaces.1.canManageBranches', false)
                ->where('tenancy.workspaces.1.canManageMembers', true)
                ->where('tenancy.workspaces.1.canInviteMembers', false)
                ->where('tenancy.workspaces.1.canViewFinancialAccounts', true)
                ->where('tenancy.workspaces.1.canManageFinancialAccounts', false)
                ->where('tenancy.workspaces.1.canReadOperations', true)
                ->where('tenancy.workspaces.1.canWriteOperations', false));
    }

    public function test_inactive_and_other_tenant_workspace_memberships_are_not_shared(): void
    {
        [$user, $tenant, $activeWorkspace] = $this->createBusinessWorkspace();
        $inactiveWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $user,
            ['name' => 'فضای غیرفعال'],
            ['name' => 'سازمان غیرفعال', 'business_type' => 'retail'],
        );
        $successor = User::factory()->create();
        $tenant->users()->attach($successor->getKey(), ['role' => 'member']);
        $inactiveWorkspace->users()->attach($successor->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        $transfer = app(TransferWorkspaceOwnership::class)->execute($inactiveWorkspace, $tenant, $user, $successor);
        app(RespondToWorkspaceOwnershipTransfer::class)->execute($transfer, $tenant, $successor, true);
        app(ManageWorkspaceMembers::class)->update($inactiveWorkspace, $tenant, $successor, $user, 'manager', 'inactive');

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);
        app(CurrentTenant::class)->set($otherTenant);
        $otherGrowthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $otherTenant->subscription()->firstOrFail()->update(['plan_id' => $otherGrowthPlan->getKey()]);
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $otherOwner,
            ['name' => 'فضای Tenant دیگر'],
            ['name' => 'سازمان Tenant دیگر', 'business_type' => 'retail'],
        );
        $otherTenant->users()->attach($user->getKey(), ['role' => 'member']);
        $otherWorkspace->users()->attach($user->getKey(), [
            'tenant_id' => $otherTenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('tenancy.workspaces', 2)
                ->where('tenancy.workspaces.1.id', $activeWorkspace->getKey()));
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    public function test_personal_finance_capabilities_remain_available_without_an_active_subscription(): void
    {
        [$owner, $tenant] = $this->createBusinessWorkspace();
        $tenant->subscription()->firstOrFail()->update([
            'status' => 'expired',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.workspaces.0.type', 'personal')
                ->where('tenancy.workspaces.0.canViewFinancialAccounts', true)
                ->where('tenancy.workspaces.0.canManageFinancialAccounts', true));
    }

    private function createBusinessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری قابلیت‌ها'],
            ['name' => 'سازمان قابلیت‌ها', 'business_type' => 'retail'],
        );

        return [$owner, $tenant, $workspace];
    }
}
