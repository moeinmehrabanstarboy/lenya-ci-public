<?php

namespace Tests\Feature\Security;

use App\Models\Branch;
use App\Models\BranchMembership;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BranchMembershipIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_rejects_branch_membership_for_a_user_from_another_tenant(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessBranch();

        $foreignUser = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($foreignUser);

        app(CurrentTenant::class)->set($tenant);

        try {
            DB::table('branch_memberships')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'user_id' => $foreignUser->getKey(),
                'role' => 'employee',
                'status' => 'active',
                'is_default' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->fail('A user from another tenant must not be assigned to this branch.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('branch_memberships', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'user_id' => $foreignUser->getKey(),
            ]);
        }
    }

    public function test_workspace_membership_cannot_be_deleted_while_branch_history_exists(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessBranch();

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(CurrentTenant::class)->set($tenant);

        $membership = BranchMembership::query()->create([
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
        ]);

        try {
            DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $member->getKey())
                ->delete();

            $this->fail('The database must preserve the parent row while branch history references it.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $member->getKey(),
                'status' => 'active',
            ]);
        }

        app(ManageWorkspaceMembers::class)->remove(
            $workspace,
            $tenant,
            $owner,
            $member,
        );

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('branch_memberships', [
            'id' => $membership->getKey(),
            'status' => 'inactive',
            'is_default' => false,
        ]);
    }

    /**
     * @return array{0: User, 1: \App\Models\Tenant, 2: \App\Models\Workspace, 3: Branch}
     */
    private function createBusinessBranch(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()
            ->where('code', 'growth')
            ->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Branch membership workspace'],
            [
                'name' => 'Branch membership organization',
                'business_type' => 'retail',
            ],
        );

        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'Branch membership branch',
                'code' => 'BRANCH-MEMBERSHIP',
                'is_main' => true,
            ],
        );

        return [$owner, $tenant, $workspace, $branch];
    }
}
