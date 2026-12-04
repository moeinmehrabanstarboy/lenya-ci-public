<?php

namespace Tests\Feature\Projects;

use App\Models\Plan;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectAccountingWorkflowTest extends TestCase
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
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    public function test_project_contract_and_weighted_progress_workflow_uses_approved_leaf_weights(): void
    {
        [$owner, $tenant, $workspace] = $this->business('پروژه آزمون');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای آزمون',
            'type' => 'customer',
        ]);
        $contractorId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'پیمانکار آزمون',
            'type' => 'supplier',
        ]);

        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'PRJ-TEST-01',
            'title' => 'ساخت سالن تولید',
            'client_party_id' => $clientId,
            'contractor_party_id' => $contractorId,
            'location' => 'تهران',
            'starts_on' => '2026-01-01',
            'ends_on' => '2027-01-01',
            'budget_amount' => '100000.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-create-test-0001',
        ]);

        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'MAIN-TEST-001',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'project-contract-test-01',
        ]);

        $revisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '90000.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '5.0000',
            'guarantee_amount' => '5000.0000',
            'starts_on' => '2026-01-01',
            'ends_on' => '2027-01-01',
            'change_summary' => 'نسخه اولیه قرارداد',
            'idempotency_key' => 'project-revision-test-01',
        ]);

        $projects->approveContractRevision($workspace->getKey(), $revisionId, $owner);
        $projects->approveContractRevision($workspace->getKey(), $revisionId, $owner);
        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $revisionId,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('project_accounting_contracts', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $contractId,
            'status' => 'active',
        ]);

        $stageA = $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'code' => 'WBS-01',
            'title' => 'زیرسازی',
            'weight_percent' => '60.0000',
            'budget_amount' => '60000.0000',
            'planned_start_on' => '2026-01-01',
            'planned_finish_on' => '2026-06-30',
            'idempotency_key' => 'project-stage-test-001',
        ]);
        $stageB = $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'code' => 'WBS-02',
            'title' => 'اجرای سازه',
            'weight_percent' => '40.0000',
            'budget_amount' => '40000.0000',
            'planned_start_on' => '2026-07-01',
            'planned_finish_on' => '2026-12-31',
            'idempotency_key' => 'project-stage-test-002',
        ]);

        $projects->approveStageWeights($workspace->getKey(), $projectId, $owner);
        $projects->approveStageWeights($workspace->getKey(), $projectId, $owner);
        $this->assertSame(2, DB::table('project_accounting_stages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('status', 'approved')
            ->count());

        $reportId = $projects->submitProgressReport($workspace->getKey(), $projectId, $owner, [
            'period_start' => '2026-06-01',
            'period_end' => '2026-06-30',
            'summary' => 'پیشرفت دوره‌ای کارگاه',
            'items' => [
                ['stage_id' => $stageA, 'physical_progress_percent' => '50.0000', 'financial_progress_percent' => '40.0000'],
                ['stage_id' => $stageB, 'physical_progress_percent' => '100.0000', 'financial_progress_percent' => '50.0000'],
            ],
            'idempotency_key' => 'project-progress-test-001',
        ]);

        $approved = $projects->approveProgressReport($workspace->getKey(), $reportId, $owner);
        $approvedRetry = $projects->approveProgressReport($workspace->getKey(), $reportId, $owner);
        $this->assertSame($approved, $approvedRetry);
        $this->assertSame(0, Decimal::compare((string) $approved['physical_progress'], '70.0000'));
        $this->assertSame(0, Decimal::compare((string) $approved['financial_progress'], '44.0000'));
        $this->assertDatabaseHas('project_accounting_progress_reports', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reportId,
            'status' => 'approved',
            'weighted_physical_progress' => '70.0000',
            'weighted_financial_progress' => '44.0000',
        ]);

        $dashboard = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $this->assertSame('70.0000', $dashboard['progress']['physical']);
        $this->assertSame('44.0000', $dashboard['progress']['financial']);
    }

    public function test_project_workflow_isolation_rejects_another_tenants_workspace(): void
    {
        [$ownerA, $tenantA, $workspaceA] = $this->business('پروژه الف');
        [, , $workspaceB] = $this->business('پروژه ب');
        app(CurrentTenant::class)->set($tenantA);

        $this->expectException(ModelNotFoundException::class);
        app(ProjectAccountingService::class)->pageData($workspaceB->getKey(), $ownerA);
    }

    public function test_member_without_project_management_permission_cannot_create_project(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کنترل دسترسی پروژه');
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        try {
            app(ProjectAccountingService::class)->createProject($workspace->getKey(), $member, [
                'code' => 'DENIED-PRJ',
                'title' => 'پروژه غیرمجاز',
                'budget_amount' => '0.0000',
                'currency' => (string) DB::table('organizations')->where('workspace_id', $workspace->getKey())->value('currency'),
                'idempotency_key' => 'project-denied-test-01',
            ]);
            $this->fail('A member without projects.manage must not create a project.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('project_accounting_projects', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'DENIED-PRJ',
            ]);
        }
    }
}
