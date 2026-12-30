<?php

namespace Tests\Feature\Workspaces;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\BuildOrganizationBranchReport;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BranchReportAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_account_cannot_read_organization_branch_report_through_service(): void
    {
        [$owner, , $workspace] = $this->scenario();
        DB::table('users')->where('id', $owner->getKey())->update(['disabled_at' => now()]);
        $this->assertNull($owner->disabled_at, 'The fixture intentionally retains a stale branch-report User instance.');

        $this->expectException(AuthorizationException::class);

        app(BuildOrganizationBranchReport::class)->execute($workspace, $owner);
    }

    public function test_inactive_tenant_member_cannot_read_branch_report_with_stale_workspace_membership(): void
    {
        [$owner, $tenant, $workspace] = $this->scenario();

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);

        app(BuildOrganizationBranchReport::class)->execute($workspace, $owner);
    }

    public function test_workspace_owner_can_view_all_branch_metrics_and_financial_summary(): void
    {
        [$owner, $tenant, $workspace, $first, $second] = $this->scenario();

        $report = app(BuildOrganizationBranchReport::class)->execute($workspace, $owner);

        $this->assertTrue($report['canViewFinancials']);
        $this->assertSame(2, $report['summary']['totalBranches']);
        $this->assertEqualsCanonicalizing(
            [$first->getKey(), $second->getKey()],
            $report['availableBranches']->pluck('id')->all(),
        );
    }

    public function test_branch_manager_can_only_view_their_assigned_branch_and_no_financial_amounts(): void
    {
        [$owner, $tenant, $workspace, $first, $second] = $this->scenario();
        $manager = User::factory()->create();

        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $first,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $report = app(BuildOrganizationBranchReport::class)->execute($workspace, $manager);

        $this->assertFalse($report['canViewFinancials']);
        $this->assertSame(1, $report['summary']['totalBranches']);
        $this->assertSame(
            [(int) $first->getKey()],
            $report['availableBranches']->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );
        $this->assertNull($report['summary']['financialByCurrency']);
        $this->assertNull($report['branches']->items()[0]->metrics['financial']);

        try {
            app(BuildOrganizationBranchReport::class)->execute($workspace, $manager, [
                'branch_ids' => [(int) $second->getKey()],
            ]);

            $this->fail('A branch manager must not request reports for another branch.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_branch_manager_with_inactive_workspace_membership_cannot_view_branch_report(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->scenario();
        $manager = User::factory()->create();

        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $manager->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);

        app(BuildOrganizationBranchReport::class)->execute($workspace, $manager);
    }

    public function test_workspace_member_without_report_permission_cannot_view_branch_comparison(): void
    {
        [$owner, $tenant, $workspace, $first] = $this->scenario();
        $member = User::factory()->create();

        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->expectException(AuthorizationException::class);

        app(BuildOrganizationBranchReport::class)->execute($workspace, $member);
    }

    /**
     * @return array{0: User, 1: \App\Models\Tenant, 2: \App\Models\Workspace, 3: Branch, 4: Branch}
     */
    private function scenario(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growth->getKey(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای گزارش شعب'],
            [
                'name' => 'سازمان گزارش شعب',
                'business_type' => 'retail',
            ],
        );

        $first = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اول',
            'code' => 'REPORT-FIRST',
            'is_main' => true,
            'status' => 'active',
        ]);
        $second = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم',
            'code' => 'REPORT-SECOND',
            'is_main' => false,
            'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $first, $second];
    }
}
