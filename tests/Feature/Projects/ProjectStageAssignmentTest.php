<?php

namespace Tests\Feature\Projects;

use App\Models\Plan;
use App\Models\User;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProjectStageAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name, 'workspace_profile' => 'contracting.company'],
            ['name' => $name.' سازمان', 'contracting_type' => 'company'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function memberWithPermissions(
        User $owner,
        $tenant,
        $workspace,
        string $roleKey,
        array $permissions,
    ): User {
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'عضو مسئول مرحله',
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);

        return $member;
    }

    private function projectAndStage(ProjectAccountingService $projects, User $owner, $tenant, $workspace, ?int $branchId = null): array
    {
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه همکاری تیمی',
            'branch_id' => $branchId,
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'stage-assignment-project-0001',
        ]);
        $stageId = $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'title' => 'مرحله مسئول‌دار',
            'weight_percent' => '100.0000',
            'budget_amount' => '0.0000',
            'idempotency_key' => 'stage-assignment-stage-0001',
        ]);

        return [$projectId, $stageId];
    }

    public function test_owner_can_assign_unassign_and_preserve_assignment_on_next_wbs_revision(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تخصیص مسئول پروژه');
        $projects = app(ProjectAccountingService::class);
        [$projectId, $stageId] = $this->projectAndStage($projects, $owner, $tenant, $workspace);
        $assignee = $this->memberWithPermissions(
            $owner,
            $tenant,
            $workspace,
            'project-stage-assignee-viewer',
            ['projects.view'],
        );

        $projects->assignStage($workspace->getKey(), $projectId, $stageId, $owner, (int) $assignee->getKey());
        $this->assertDatabaseHas('project_accounting_stage_assignments', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'stage_id' => $stageId,
            'assignee_user_id' => $assignee->getKey(),
            'assigned_by' => $owner->getKey(),
        ]);

        $dashboard = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $assignedStage = $dashboard['wbsStages']->firstWhere('id', $stageId);
        $this->assertSame((int) $assignee->getKey(), $assignedStage->assignee_user_id);
        $this->assertSame($assignee->name, $assignedStage->assignee_name);
        $this->assertContains(
            ['id' => (int) $assignee->getKey(), 'name' => $assignee->name],
            $dashboard['stageAssignees'],
        );

        $projects->approveStageWeights($workspace->getKey(), $projectId, $owner);
        $projects->createWbsRevision($workspace->getKey(), $projectId, $owner, [
            'reason' => 'برنامه‌ریزی نسخه بعدی پروژه',
            'idempotency_key' => 'stage-assignment-next-wbs-0001',
        ]);

        $nextDashboard = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $clonedStage = $nextDashboard['wbsStages']->first();
        $this->assertNotSame($stageId, (int) $clonedStage->id);
        $this->assertSame((int) $assignee->getKey(), $clonedStage->assignee_user_id);
        $this->assertSame($assignee->name, $clonedStage->assignee_name);

        $projects->assignStage($workspace->getKey(), $projectId, (int) $clonedStage->id, $owner, null);
        $this->assertDatabaseMissing('project_accounting_stage_assignments', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'stage_id' => $clonedStage->id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'projects.stage.assignment_changed',
            'subject_id' => $stageId,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'projects.stage.assignment_changed',
            'subject_id' => $clonedStage->id,
        ]);
    }

    public function test_assignment_rejects_a_workspace_member_without_projects_view(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کنترل مجوز مسئول پروژه');
        $projects = app(ProjectAccountingService::class);
        [$projectId, $stageId] = $this->projectAndStage($projects, $owner, $tenant, $workspace);
        $member = $this->memberWithPermissions(
            $owner,
            $tenant,
            $workspace,
            'project-stage-no-viewer',
            [],
        );

        try {
            $projects->assignStage($workspace->getKey(), $projectId, $stageId, $owner, (int) $member->getKey());
            $this->fail('A user without projects.view must not be assigned to a project stage.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('assignee_user_id', $exception->errors());
        }

        $this->assertDatabaseMissing('project_accounting_stage_assignments', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'stage_id' => $stageId,
        ]);
    }

    public function test_assignment_rejects_a_member_who_only_has_access_to_another_branch(): void
    {
        [$owner, $tenant, $workspace] = $this->business('محدودیت شعبه مسئول پروژه');
        $sourceBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه پروژه',
            'code' => 'STAGE-PROJECT-A',
            'is_main' => false,
            'status' => 'active',
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه عضو',
            'code' => 'STAGE-MEMBER-B',
            'is_main' => false,
            'status' => 'active',
        ]);

        $projects = app(ProjectAccountingService::class);
        [$projectId, $stageId] = $this->projectAndStage(
            $projects, $owner, $tenant, $workspace, (int) $sourceBranch->getKey(),
        );
        $member = $this->memberWithPermissions(
            $owner, $tenant, $workspace, 'project-stage-other-branch-viewer', ['projects.view'],
        );
        app(ManageBranchMembers::class)->add(
            $otherBranch, $owner, (int) $member->getKey(), 'viewer',
        );

        try {
            $projects->assignStage($workspace->getKey(), $projectId, $stageId, $owner, (int) $member->getKey());
            $this->fail('A member scoped to another branch must not receive this project stage.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('assignee_user_id', $exception->errors());
        }

        $this->assertDatabaseMissing('project_accounting_stage_assignments', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'stage_id' => $stageId,
        ]);
    }
}
