<?php

namespace Tests\Feature\Workspaces;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\User;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\Workspaces\UpdateBranch;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BranchMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_membership_requires_active_tenant_and_workspace_memberships(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $outsider = User::factory()->create();

        try {
            app(ManageBranchMembers::class)->add(
                $branch,
                $owner,
                (int) $outsider->getKey(),
                'employee',
            );

            $this->fail('A user outside the active tenant must not be assigned to a branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('user_id', $exception->errors());
        }

        $this->assertDatabaseMissing('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $outsider->getKey(),
        ]);
    }

    public function test_staff_can_be_assigned_to_multiple_branches_with_only_one_default(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $secondBranch = $this->createBranch($workspace, $owner, 'شعبه دوم', 'STAFF-SECOND');

        $staff = $this->addWorkspaceMember($tenant, $workspace);

        $manager = app(ManageBranchMembers::class);
        $manager->add($branch, $owner, (int) $staff->getKey(), 'employee');
        $manager->add($secondBranch, $owner, (int) $staff->getKey(), 'supervisor');

        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $staff->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
        ]);
        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $secondBranch->getKey(),
            'user_id' => $staff->getKey(),
            'role' => 'supervisor',
            'status' => 'active',
            'is_default' => false,
        ]);

        $this->assertSame(
            1,
            $staff->branchMemberships()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_default', true)
                ->count(),
        );
    }

    public function test_authorized_manager_can_change_a_staff_members_default_branch(): void
    {
        [$owner, $tenant, $workspace, $first] = $this->createScenario();
        $second = $this->createBranch($workspace, $owner, 'شعبه دوم', 'STAFF-DEFAULT-SECOND');
        $staff = $this->addWorkspaceMember($tenant, $workspace);

        $service = app(ManageBranchMembers::class);
        $service->add($first, $owner, (int) $staff->getKey(), 'employee');
        $service->add($second, $owner, (int) $staff->getKey(), 'employee');
        $service->makeDefault($second, $owner, $staff);

        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $first->getKey(),
            'user_id' => $staff->getKey(),
            'is_default' => false,
        ]);
        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $second->getKey(),
            'user_id' => $staff->getKey(),
            'is_default' => true,
        ]);
        $this->assertSame(
            1,
            $staff->branchMemberships()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_default', true)
                ->count(),
        );
    }

    public function test_staff_transfer_deactivates_source_and_preserves_role_and_default_in_destination(): void
    {
        [$owner, $tenant, $workspace, $source] = $this->createScenario();
        $destination = $this->createBranch($workspace, $owner, 'شعبه مقصد', 'STAFF-DESTINATION');
        $staff = $this->addWorkspaceMember($tenant, $workspace);

        $manager = app(ManageBranchMembers::class);
        $manager->add($source, $owner, (int) $staff->getKey(), 'supervisor');
        $manager->transfer($source, $owner, $staff, (int) $destination->getKey());

        $this->assertDatabaseHas('branch_memberships', [
            'branch_id' => $source->getKey(),
            'user_id' => $staff->getKey(),
            'role' => 'supervisor',
            'status' => 'inactive',
            'is_default' => false,
        ]);
        $this->assertDatabaseHas('branch_memberships', [
            'branch_id' => $destination->getKey(),
            'user_id' => $staff->getKey(),
            'role' => 'supervisor',
            'status' => 'active',
            'is_default' => true,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'workspace.branch.member.transferred_out',
            'subject_id' => $staff->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'workspace.branch.member.transferred_in',
            'subject_id' => $staff->getKey(),
        ]);
    }

    public function test_branch_membership_audit_cannot_reference_a_branch_from_another_tenant(): void
    {
        [$ownerA, $tenantA, $workspaceA] = $this->createScenario();
        [, , , $branchB] = $this->createScenario();

        $this->expectException(AuthorizationException::class);

        app(RecordAuditEvent::class)->execute(
            $tenantA,
            $workspaceA,
            $ownerA,
            'workspace.branch.member.added',
            (int) $ownerA->getKey(),
            [
                'branch_id' => (int) $branchB->getKey(),
                'role' => 'employee',
                'status' => 'active',
                'is_default' => false,
            ],
        );
    }

    public function test_staff_cannot_be_added_to_an_inactive_organization(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $staff = $this->addWorkspaceMember($tenant, $workspace);
        $workspace->organization()->update(['status' => 'inactive']);

        try {
            app(ManageBranchMembers::class)->add(
                $branch,
                $owner,
                (int) $staff->getKey(),
                'employee',
            );

            $this->fail('Staff assignment must be rejected for an inactive organization.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('organization', $exception->errors());
        }

        $this->assertDatabaseMissing('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $staff->getKey(),
        ]);
    }

    public function test_branch_cannot_be_deactivated_while_active_staff_are_assigned(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $staff = $this->addWorkspaceMember($tenant, $workspace);

        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $staff->getKey(),
            'employee',
        );

        try {
            app(UpdateBranch::class)->execute(
                $branch,
                $owner,
                ['status' => 'inactive'],
            );

            $this->fail('A branch with active staff must not be deactivated before staff reassignment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertDatabaseHas('branches', [
            'id' => $branch->getKey(),
            'status' => 'active',
        ]);
    }

    public function test_branch_membership_cannot_be_reactivated_without_active_workspace_membership(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $staff = $this->addWorkspaceMember($tenant, $workspace);

        $service = app(ManageBranchMembers::class);
        $service->add($branch, $owner, (int) $staff->getKey(), 'employee');

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $staff->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(ValidationException::class);

        $service->update($branch, $owner, $staff, 'employee', 'active');
    }

    public function test_deactivating_workspace_membership_deactivates_branch_memberships_and_keeps_history(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $staff = $this->addWorkspaceMember($tenant, $workspace);
        $branchMembers = app(ManageBranchMembers::class);
        $branchMembers->add($branch, $owner, (int) $staff->getKey(), 'employee');

        app(ManageWorkspaceMembers::class)->update(
            $workspace,
            $tenant,
            $owner,
            $staff,
            'member',
            'inactive',
        );

        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'inactive',
            'is_default' => false,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'workspace.branch.member.workspace_access_revoked',
            'subject_id' => $staff->getKey(),
        ]);
    }

    public function test_removing_workspace_membership_preserves_inactive_branch_membership_history(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $staff = $this->addWorkspaceMember($tenant, $workspace);
        app(ManageBranchMembers::class)->add($branch, $owner, (int) $staff->getKey(), 'employee');

        app(ManageWorkspaceMembers::class)->remove(
            $workspace,
            $tenant,
            $owner,
            $staff,
        );

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'inactive',
            'is_default' => false,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'workspace.branch.member.workspace_access_revoked',
            'subject_id' => $staff->getKey(),
        ]);
    }

    public function test_readding_workspace_member_does_not_restore_old_branch_permissions(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $staff = $this->addWorkspaceMember($tenant, $workspace);

        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $staff->getKey(),
            'employee',
        );

        $workspaceMembers = app(ManageWorkspaceMembers::class);
        $workspaceMembers->remove($workspace, $tenant, $owner, $staff);
        $workspaceMembers->add($workspace, $tenant, $owner, $staff->email, 'member');

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'active',
            'role' => 'member',
        ]);
        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'inactive',
            'is_default' => false,
        ]);
    }

    public function test_inactive_tenant_member_cannot_use_stale_workspace_and_branch_access_to_view_staff(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $branchManager = $this->addWorkspaceMember($tenant, $workspace);
        $service = app(ManageBranchMembers::class);
        $service->add($branch, $owner, (int) $branchManager->getKey(), 'branch_manager');

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $branchManager->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);

        $service->listing($branch, $branchManager);
    }

    public function test_inactive_workspace_member_cannot_use_stale_branch_access_to_view_staff(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $branchManager = $this->addWorkspaceMember($tenant, $workspace);

        $service = app(ManageBranchMembers::class);
        $service->add($branch, $owner, (int) $branchManager->getKey(), 'branch_manager');

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $branchManager->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);

        $service->listing($branch, $branchManager);
    }

    public function test_inactive_workspace_member_cannot_manage_staff_using_stale_branch_role(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $branchManager = $this->addWorkspaceMember($tenant, $workspace);
        $staff = $this->addWorkspaceMember($tenant, $workspace);

        $service = app(ManageBranchMembers::class);
        $service->add($branch, $owner, (int) $branchManager->getKey(), 'branch_manager');

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $branchManager->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);

        $service->add($branch, $branchManager, (int) $staff->getKey(), 'employee');
    }

    public function test_branch_manager_cannot_grant_another_manager_role(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $branchManager = $this->addWorkspaceMember($tenant, $workspace);
        $staff = $this->addWorkspaceMember($tenant, $workspace);

        $service = app(ManageBranchMembers::class);
        $service->add($branch, $owner, (int) $branchManager->getKey(), 'branch_manager');

        $this->expectException(AuthorizationException::class);

        $service->add($branch, $branchManager, (int) $staff->getKey(), 'branch_manager');
    }

    public function test_branch_manager_cannot_manage_staff_in_another_branch(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $otherBranch = $this->createBranch($workspace, $owner, 'شعبه دیگر', 'STAFF-OTHER');
        $branchManager = $this->addWorkspaceMember($tenant, $workspace);
        $staff = $this->addWorkspaceMember($tenant, $workspace);

        $service = app(ManageBranchMembers::class);
        $service->add($branch, $owner, (int) $branchManager->getKey(), 'branch_manager');

        $this->expectException(AuthorizationException::class);

        $service->add($otherBranch, $branchManager, (int) $staff->getKey(), 'employee');
    }

    /**
     * @return array{0: User, 1: \App\Models\Tenant, 2: \App\Models\Workspace, 3: Branch}
     */

    public function test_disabled_main_account_cannot_be_added_to_a_branch(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $staff = $this->addWorkspaceMember($tenant, $workspace);
        $staff->forceFill(['disabled_at' => now()])->save();

        try {
            app(ManageBranchMembers::class)->add($branch, $owner, (int) $staff->getKey(), 'employee');
            $this->fail('A disabled main account cannot receive a Branch membership.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('user_id', $exception->errors());
        }

        $this->assertDatabaseMissing('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'active',
        ]);
    }

    public function test_disabled_main_account_cannot_reactivate_or_transfer_branch_membership(): void
    {
        [$owner, $tenant, $workspace, $source] = $this->createScenario();
        $destination = $this->createBranch($workspace, $owner, 'شعبه مقصد حساب غیرفعال', 'DISABLED-MEMBER-DEST');
        $staff = $this->addWorkspaceMember($tenant, $workspace);
        $service = app(ManageBranchMembers::class);
        $service->add($source, $owner, (int) $staff->getKey(), 'employee');
        $service->update($source, $owner, $staff, null, 'inactive');
        $staff->forceFill(['disabled_at' => now()])->save();

        try {
            $service->update($source, $owner, $staff, null, 'active');
            $this->fail('A disabled main account cannot reactivate its Branch membership.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $source->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'inactive',
        ]);

        try {
            $service->transfer($source, $owner, $staff, (int) $destination->getKey());
            $this->fail('A disabled main account cannot be transferred to another Branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('member', $exception->errors());
        }

        $this->assertDatabaseMissing('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $destination->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'active',
        ]);
    }


    private function createScenario(): array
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
            ['name' => 'فضای کاری کارکنان شعب'],
            [
                'name' => 'سازمان کارکنان شعب',
                'business_type' => 'retail',
            ],
        );

        $branch = $this->createBranch($workspace, $owner, 'شعبه اول', 'STAFF-FIRST');

        return [$owner, $tenant, $workspace, $branch];
    }

    private function createBranch(
        \App\Models\Workspace $workspace,
        User $owner,
        string $name,
        string $code,
    ): Branch {
        return app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => $name,
                'code' => $code,
                'is_main' => false,
                'status' => 'active',
            ],
        );
    }

    private function addWorkspaceMember(
        \App\Models\Tenant $tenant,
        \App\Models\Workspace $workspace,
    ): User {
        $staff = User::factory()->create();
        $tenant->users()->attach($staff->getKey(), ['role' => 'member']);
        $workspace->users()->attach($staff->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        return $staff;
    }

    public function test_disabled_account_cannot_be_added_to_a_branch_even_when_tenant_and_workspace_memberships_are_active(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $staff = $this->addWorkspaceMember($tenant, $workspace);
        $staff->forceFill(['disabled_at' => now()])->save();

        try {
            app(ManageBranchMembers::class)->add(
                $branch,
                $owner,
                (int) $staff->getKey(),
                'employee',
            );
            $this->fail('A disabled main account cannot receive a new active Branch membership.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('user_id', $exception->errors());
        }

        $this->assertDatabaseMissing('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'active',
        ]);
    }


    public function test_disabled_account_cannot_reactivate_a_branch_membership(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $staff = $this->addWorkspaceMember($tenant, $workspace);
        $service = app(ManageBranchMembers::class);
        $service->add($branch, $owner, (int) $staff->getKey(), 'employee');
        $service->update($branch, $owner, $staff, null, 'inactive');

        $staff->forceFill(['disabled_at' => now()])->save();

        try {
            $service->update($branch, $owner, $staff, null, 'active');
            $this->fail('A disabled main account cannot reactivate a Branch membership.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'inactive',
        ]);
    }


    public function test_disabled_account_cannot_be_transferred_to_another_branch(): void
    {
        [$owner, $tenant, $workspace, $source] = $this->createScenario();
        $destination = $this->createBranch($workspace, $owner, 'شعبه مقصد حساب غیرفعال', 'DISABLED-DESTINATION');
        $staff = $this->addWorkspaceMember($tenant, $workspace);
        $service = app(ManageBranchMembers::class);
        $service->add($source, $owner, (int) $staff->getKey(), 'employee');

        $staff->forceFill(['disabled_at' => now()])->save();

        try {
            $service->transfer($source, $owner, $staff, (int) $destination->getKey());
            $this->fail('A disabled main account cannot receive a new active Branch membership during transfer.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('member', $exception->errors());
        }

        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $source->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'active',
        ]);
        $this->assertDatabaseMissing('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $destination->getKey(),
            'user_id' => $staff->getKey(),
            'status' => 'active',
        ]);
    }



    public function test_disabled_account_cannot_read_branch_staff_with_a_stale_user_model(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createScenario();
        $staleOwner = User::query()->findOrFail($owner->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        app(ManageBranchMembers::class)->listing($branch, $staleOwner);
    }


}
