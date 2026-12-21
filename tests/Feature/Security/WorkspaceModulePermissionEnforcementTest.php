<?php

namespace Tests\Feature\Security;

use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Hospitality\HospitalityService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\Workspaces\ManageWorkspaceRoles;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceModulePermissionEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_view_permission_does_not_grant_store_mutations(): void
    {
        [$owner, $tenant, $workspace] = $this->workspace('retail');
        app(CurrentTenant::class)->set($tenant);

        $role = $this->createRole($owner, $tenant, $workspace, 'فروشنده مشاهده‌گر', ['store.view']);
        $member = $this->assignRole($owner, $tenant, $workspace, 'store-viewer', $role);

        $page = app(SharedOperationsService::class)->pageData(
            $workspace->getKey(),
            $member,
            'inventory',
        );

        $this->assertFalse($page['canManage']);
        $this->assertFalse($page['canManageInventory']);

        try {
            app(SharedOperationsService::class)->storeParty($workspace->getKey(), $member, [
                'name' => 'ثبت غیرمجاز',
                'type' => 'customer',
            ]);

            $this->fail('store.view must not authorize store writes.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('operations_parties', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'ثبت غیرمجاز',
            ]);
        }
    }

    public function test_store_manage_permission_authorizes_store_mutations_without_finance_access(): void
    {
        [$owner, $tenant, $workspace] = $this->workspace('retail');
        app(CurrentTenant::class)->set($tenant);

        $role = $this->createRole($owner, $tenant, $workspace, 'مدیر فروشگاه', ['store.manage']);
        $member = $this->assignRole($owner, $tenant, $workspace, 'store-manager', $role);

        app(SharedOperationsService::class)->storeParty($workspace->getKey(), $member, [
            'name' => 'مشتری مجاز',
            'type' => 'customer',
        ]);

        $this->assertDatabaseHas('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'مشتری مجاز',
        ]);

        $this->assertFalse(app(WorkspacePermission::class)->allows(
            $role,
            'finance.manage',
        ));
    }

    public function test_hospitality_view_and_manage_permissions_are_separate(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->workspace('hospitality');
        app(CurrentTenant::class)->set($tenant);

        $viewRole = $this->createRole($owner, $tenant, $workspace, 'پذیرش‌گر مشاهده‌گر', ['hospitality.view']);
        $viewer = $this->assignRole($owner, $tenant, $workspace, 'hospitality-viewer', $viewRole);

        $page = app(HospitalityService::class)->pageData(
            $workspace->getKey(),
            $branch->getKey(),
            $viewer,
        );

        $this->assertFalse($page['canManage']);

        try {
            app(HospitalityService::class)->createRoomType(
                $workspace->getKey(),
                $branch->getKey(),
                $viewer,
                [
                    'name' => 'نباید ایجاد شود',
                    'capacity' => 2,
                ],
            );

            $this->fail('hospitality.view must not authorize room-type creation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('hospitality_room_types', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'نباید ایجاد شود',
            ]);
        }

        $manageRole = $this->createRole($owner, $tenant, $workspace, 'مدیر اقامتگاه', ['hospitality.manage']);
        $manager = $this->assignRole($owner, $tenant, $workspace, 'hospitality-manager', $manageRole);

        app(HospitalityService::class)->createRoomType(
            $workspace->getKey(),
            $branch->getKey(),
            $manager,
            [
                'name' => 'اتاق مدیریتی',
                'capacity' => 2,
            ],
        );

        $this->assertDatabaseHas('hospitality_room_types', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'RT-01',
            'name' => 'اتاق مدیریتی',
        ]);
    }

    public function test_finance_view_role_can_read_accounts_and_ledger_but_cannot_mutate_finances(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->workspace('retail');
        app(CurrentTenant::class)->set($tenant);

        $role = $this->createRole($owner, $tenant, $workspace, 'حسابدار مشاهده‌گر', ['finance.view']);
        $viewer = $this->assignRole($owner, $tenant, $workspace, 'finance-viewer', $role);

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.financial-accounts.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/financial-accounts/index')
                ->where('canManage', false));

        $this->get(route('workspaces.ledger.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/ledger/index')
                ->where('canManage', false)
                ->where('canViewReports', false));

        $this->get(route('workspaces.budgets.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/budgets/index')
                ->where('canManage', false));

        $this->get(route('workspaces.financial-reports.index', $workspace))
            ->assertForbidden();

        app(CurrentTenant::class)->set($tenant);

        try {
            app(CreateFinancialAccount::class)->execute(
                $workspace,
                $viewer,
                [
                    'name' => 'حساب غیرمجاز',
                    'type' => 'cash',
                    'currency' => 'USD',
                    'branch_id' => $branch->getKey(),
                ],
            );

            $this->fail('finance.view must not authorize financial account creation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('financial_accounts', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'حساب غیرمجاز',
            ]);
        }
    }

    public function test_custom_branches_view_role_can_open_branch_list_but_cannot_create_branches(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->workspace('retail');
        $role = $this->createRole($owner, $tenant, $workspace, 'مشاهده‌گر شعب', ['branches.view']);
        $viewer = $this->assignRole($owner, $tenant, $workspace, 'branch-viewer', $role);

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.branches.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/branches/index')
                ->where('canManageBranches', false)
                ->where('branchQuota.limit', 10)
                ->where('branches.data.0.can_view_staff', false)
                ->where('branches.data.0.can_view_transfers', false)
                ->where('branches.data.0.can_view_operations', false)
                ->has('branches.data', 1));

        $this->get(route('branches.members.index', $branch))
            ->assertForbidden();

        app(CurrentTenant::class)->set($tenant);

        $staffViewerRole = $this->createRole(
            $owner,
            $tenant,
            $workspace,
            'مشاهده‌گر کارکنان',
            ['members.view'],
        );
        $staffViewer = $this->assignRole(
            $owner,
            $tenant,
            $workspace,
            'staff-viewer',
            $staffViewerRole,
        );

        $this->actingAs($staffViewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('branches.members.index', $branch))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/branches/members/index')
                ->where('canManage', false)
                ->where('canAssignElevatedRoles', false)
                ->where('availableMembers', [])
                ->where('availableBranches', []));

        $this->post(route('branches.members.store', $branch), [
            'user_id' => $owner->getKey(),
            'role' => 'employee',
        ])->assertForbidden();

        app(CurrentTenant::class)->set($tenant);

        try {
            app(CreateBranch::class)->execute($workspace, $viewer, [
                'name' => 'شعبه غیرمجاز',
                'code' => 'DENIED-BRANCH',
                'status' => 'active',
            ]);

            $this->fail('branches.view must not authorize branch creation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('branches', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'DENIED-BRANCH',
            ]);
        }
    }

    public function test_custom_branch_manager_cannot_assign_elevated_branch_staff_roles(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->workspace('retail');
        app(CurrentTenant::class)->set($tenant);

        $role = $this->createRole($owner, $tenant, $workspace, 'مدیر محدود شعبه', ['branches.manage']);
        $customManager = $this->assignRole($owner, $tenant, $workspace, 'custom-branch-manager', $role);
        $target = User::factory()->create([
            'email' => 'branch-staff-target@example.test',
        ]);
        $tenant->users()->attach($target->getKey(), ['role' => 'member']);
        $workspace->users()->attach($target->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($customManager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('branches.members.index', $branch))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/branches/members/index')
                ->where('canManage', true)
                ->where('canAssignElevatedRoles', false)
                ->where('availableMembers', function ($members) use ($target): bool {
                    return collect($members)->contains(
                        static fn (array $member): bool => (int) $member['id'] === (int) $target->getKey(),
                    );
                }));

        app(CurrentTenant::class)->set($tenant);

        try {
            app(ManageBranchMembers::class)->add(
                $branch,
                $customManager,
                $target->getKey(),
                'branch_manager',
            );

            $this->fail('A custom branches.manage role must not assign elevated branch-manager roles.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('branch_memberships', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'user_id' => $target->getKey(),
            ]);
        }

        app(ManageBranchMembers::class)->add(
            $branch,
            $customManager,
            $target->getKey(),
            'employee',
        );

        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $target->getKey(),
            'role' => 'employee',
            'status' => 'active',
        ]);
    }

    public function test_custom_branch_manager_cannot_transfer_elevated_branch_staff_roles(): void
    {
        [$owner, $tenant, $workspace, $sourceBranch] = $this->workspace('retail');
        app(CurrentTenant::class)->set($tenant);

        $destinationBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مقصد',
            'code' => 'MODULE-DEST',
            'status' => 'active',
        ]);
        $role = $this->createRole($owner, $tenant, $workspace, 'مدیر محدود انتقال', ['branches.manage']);
        $customManager = $this->assignRole($owner, $tenant, $workspace, 'custom-transfer-manager', $role);
        $target = User::factory()->create([
            'email' => 'elevated-transfer-target@example.test',
        ]);
        $tenant->users()->attach($target->getKey(), ['role' => 'member']);
        $workspace->users()->attach($target->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $sourceBranch->getKey(),
            'user_id' => $target->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(ManageBranchMembers::class)->makeDefault(
                $sourceBranch,
                $customManager,
                $target,
            );

            $this->fail('A custom branches.manage role must not change a branch manager default.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('branch_memberships', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $sourceBranch->getKey(),
                'user_id' => $target->getKey(),
                'role' => 'branch_manager',
                'status' => 'active',
                'is_default' => false,
            ]);
        }

        try {
            app(ManageBranchMembers::class)->transfer(
                $sourceBranch,
                $customManager,
                $target,
                $destinationBranch->getKey(),
            );

            $this->fail('A custom branches.manage role must not transfer elevated branch staff.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('branch_memberships', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $sourceBranch->getKey(),
                'user_id' => $target->getKey(),
                'role' => 'branch_manager',
                'status' => 'active',
            ]);
            $this->assertDatabaseMissing('branch_memberships', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $destinationBranch->getKey(),
                'user_id' => $target->getKey(),
            ]);
        }
    }

    public function test_custom_members_view_role_can_open_directory_but_cannot_manage_members(): void
    {
        [$owner, $tenant, $workspace] = $this->workspace('retail');
        $role = $this->createRole($owner, $tenant, $workspace, 'مشاهده‌گر اعضا', ['members.view']);
        $viewer = $this->assignRole($owner, $tenant, $workspace, 'member-viewer', $role);

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.members.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/members/index')
                ->where('canManageMembers', false)
                ->where('memberQuota.limit', 1000)
                ->has('members', 2));

        app(CurrentTenant::class)->set($tenant);

        try {
            app(ManageWorkspaceMembers::class)->add(
                $workspace,
                $tenant,
                $viewer,
                'not-added@example.test',
                'member',
            );

            $this->fail('members.view must not authorize member management.');
        } catch (AuthorizationException) {
            $this->assertSame(
                2,
                DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
            );
        }
    }


    public function test_operational_writes_recheck_persisted_account_disable_state_when_given_a_stale_user_model(): void
    {
        [$owner, $tenant, $workspace] = $this->workspace('retail');
        $staleOwner = User::query()->findOrFail($owner->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        app(CurrentTenant::class)->set($tenant);

        try {
            app(SharedOperationsService::class)->storeParty(
                (int) $workspace->getKey(),
                $staleOwner,
                [
                    'name' => 'must-not-be-created-after-account-disable',
                    'type' => 'customer',
                ],
            );
            $this->fail('Operational services must check the persisted account state, not a potentially stale User model.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('operations_parties', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'must-not-be-created-after-account-disable',
            ]);
        }
    }

    private function workspace(string $businessType): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای دسترسی ماژول'],
            ['name' => 'سازمان دسترسی ماژول', 'business_type' => $businessType],
        );

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی',
            'code' => 'MODULE-MAIN',
            'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }

    private function createRole($owner, $tenant, $workspace, string $name, array $permissions): string
    {
        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            $name,
            $permissions,
        );

        return (string) DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', $name)
            ->value('role_key');
    }

    private function assignRole($owner, $tenant, $workspace, string $suffix, string $role): User
    {
        $member = User::factory()->create([
            'email' => $suffix.'@example.test',
        ]);

        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageWorkspaceMembers::class)->update(
            $workspace,
            $tenant,
            $owner,
            $member,
            $role,
            'active',
        );

        return $member;
    }
}
