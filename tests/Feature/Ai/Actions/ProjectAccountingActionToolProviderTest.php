<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\ProjectAccountingActionToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ProjectAccountingActionToolProviderTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_project_and_daily_log_tools_are_profile_scoped_and_preview_without_writes(): void
    {
        [, $tenant, $workspace, $context] = $this->createContractingContext();
        $provider = app(ProjectAccountingActionToolProvider::class);
        $definitions = $provider->definitions($context);
        $keys = array_column($definitions, 'key');

        $this->assertSame([
            'projects.daily_log.create',
            'projects.stage.create',
            'projects.stage.update',
            'projects.wbs.revision.create',
            'projects.wbs.revision.approve',
            'projects.wbs.revision.cancel',
            'projects.progress_report.submit',
            'projects.progress_report.approve',
            'projects.progress_report.reject',
            'projects.contract.revision.create',
            'projects.contract.revision.cancel',
            'projects.valuation.draft.create',
            'projects.valuation.draft.cancel',
            'projects.contract.draft.create',
        ], $keys);
        $registryKeys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('projects.project.create', $registryKeys);
        $this->assertContains('projects.contract.draft.create', $registryKeys);
        foreach ($definitions as $definition) {
            $requiresFinanceManage = str_starts_with($definition['key'], 'projects.contract.')
                || str_starts_with($definition['key'], 'projects.valuation.');
            $expectedPermissions = $requiresFinanceManage
                ? ['projects.manage', 'finance.manage']
                : ['projects.manage'];
            $this->assertSame($expectedPermissions, $definition['permissions']);
            $this->assertSame('medium', $definition['risk']);
            $this->assertTrue($definition['requires_approval']);
        }

        $projectPreview = app(ToolRegistry::class)->preview('projects.project.create', [
            'title' => 'پروژه آزمایشی',
        ], $context);
        $this->assertSame('projects.project.create', $projectPreview['operation']);

        $logPreview = app(ToolRegistry::class)->preview('projects.daily_log.create', [
            'project_id' => 1,
            'log_date' => '2027-01-02',
            'work_description' => 'اجرای عملیات آزمایشی',
        ], $context);
        $this->assertSame('projects.daily_log.create', $logPreview['operation']);

        $stagePreview = app(ToolRegistry::class)->preview('projects.stage.create', [
            'project_id' => 1,
            'title' => 'مرحله آزمایشی',
        ], $context);
        $this->assertSame('projects.stage.create', $stagePreview['operation']);

        $contractPreview = app(ToolRegistry::class)->preview('projects.contract.draft.create', [
            'project_id' => 1,
            'contract_number' => 'DRAFT-TEST-001',
            'contract_type' => 'main',
            'counterparty_party_id' => 1,
        ], $context);
        $this->assertSame('projects.contract.draft.create', $contractPreview['operation']);

        $this->assertSame(0, DB::table('project_accounting_projects')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('project_accounting_daily_logs')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('ai_action_runs')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_wbs_and_progress_report_lifecycle_is_previewed_approved_and_idempotent(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createContractingContext();
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه چرخه ساختار و پیشرفت',
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'ai-project-progress-setup-0001',
        ]);
        $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'title' => 'مرحله نهایی',
            'weight_percent' => '100',
            'budget_amount' => '125.0000',
            'idempotency_key' => 'ai-project-progress-stage-0001',
        ]);
        $draftRevisionId = (int) DB::table('project_accounting_wbs_revisions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('status', 'draft')
            ->value('id');
        $actions = app(ActionLifecycleService::class);

        $wbsApproval = $actions->createPreview(
            'projects.wbs.revision.approve',
            ['project_id' => $projectId, 'revision_id' => $draftRevisionId],
            'ai-project-wbs-approve-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $wbsApproval->status);
        $actions->approve($wbsApproval->public_id, $wbsApproval->snapshot_hash, $context);
        $wbsCompleted = $actions->execute($wbsApproval->public_id, $wbsApproval->snapshot_hash, $context);
        $this->assertSame('approved', $wbsCompleted->result['status']);
        $this->assertDatabaseHas('project_accounting_wbs_revisions', [
            'id' => $draftRevisionId,
            'status' => 'approved',
            'approved_by' => $owner->getKey(),
        ]);

        $revisionPreview = $actions->createPreview(
            'projects.wbs.revision.create',
            ['project_id' => $projectId, 'reason' => 'اصلاح برنامه اجرایی'],
            'ai-project-wbs-revision-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $revisionPreview->status);
        $this->assertSame(0, DB::table('project_accounting_wbs_revisions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('status', 'draft')
            ->count());
        $actions->approve($revisionPreview->public_id, $revisionPreview->snapshot_hash, $context);
        $revisionCompleted = $actions->execute($revisionPreview->public_id, $revisionPreview->snapshot_hash, $context);
        $this->assertSame('draft_created', $revisionCompleted->result['status']);
        $newRevisionId = (int) $revisionCompleted->result['record_id'];
        $clonedStageId = (int) DB::table('project_accounting_stages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('wbs_revision_id', $newRevisionId)
            ->value('id');
        $this->assertGreaterThan(0, $clonedStageId);

        $stageUpdate = $actions->createPreview(
            'projects.stage.update',
            ['project_id' => $projectId, 'stage_id' => $clonedStageId, 'title' => 'مرحله نهایی اصلاح‌شده'],
            'ai-project-stage-update-action-0001',
            $context,
        );
        $actions->approve($stageUpdate->public_id, $stageUpdate->snapshot_hash, $context);
        $stageUpdated = $actions->execute($stageUpdate->public_id, $stageUpdate->snapshot_hash, $context);
        $this->assertSame('updated', $stageUpdated->result['status']);
        $this->assertDatabaseHas('project_accounting_stages', [
            'id' => $clonedStageId,
            'title' => 'مرحله نهایی اصلاح‌شده',
            'weight_percent' => '100.0000',
            'budget_amount' => '125.0000',
            'status' => 'draft',
        ]);

        $newWbsApproval = $actions->createPreview(
            'projects.wbs.revision.approve',
            ['project_id' => $projectId, 'revision_id' => $newRevisionId],
            'ai-project-wbs-approve-action-0002',
            $context,
        );
        $actions->approve($newWbsApproval->public_id, $newWbsApproval->snapshot_hash, $context);
        $actions->execute($newWbsApproval->public_id, $newWbsApproval->snapshot_hash, $context);

        $reportArguments = [
            'project_id' => $projectId,
            'period_start' => today()->toDateString(),
            'period_end' => today()->addDays(6)->toDateString(),
            'summary' => 'گزارش پیشرفت هفتگی',
            'items' => [[
                'stage_id' => $clonedStageId,
                'physical_progress_percent' => '25',
                'financial_progress_percent' => '20',
                'notes' => 'پیشرفت مرحله در بازه گزارش',
            ]],
        ];
        $reportPreview = $actions->createPreview(
            'projects.progress_report.submit',
            $reportArguments,
            'ai-project-progress-submit-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $reportPreview->status);
        $this->assertSame(0, DB::table('project_accounting_progress_reports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->count());
        $actions->approve($reportPreview->public_id, $reportPreview->snapshot_hash, $context);
        $submitted = $actions->execute($reportPreview->public_id, $reportPreview->snapshot_hash, $context);
        $this->assertSame('submitted', $submitted->result['status']);
        $reportId = (int) $submitted->result['record_id'];
        $this->assertDatabaseHas('project_accounting_progress_reports', [
            'id' => $reportId,
            'status' => 'submitted',
            'submitted_by' => $owner->getKey(),
        ]);
        $reportDetails = app(ToolRegistry::class)->preview('projects.progress.report.details.read', [
            'project_id' => $projectId,
            'report_id' => $reportId,
            'limit' => 10,
        ], $context);
        $this->assertSame('گزارش پیشرفت هفتگی', $reportDetails['report']['summary']);
        $this->assertSame(1, $reportDetails['item_total']);
        $this->assertFalse($reportDetails['items_truncated']);
        $this->assertSame('مرحله نهایی اصلاح‌شده', $reportDetails['items'][0]['stage_title']);
        $this->assertSame('25.0000', $reportDetails['items'][0]['physical_progress_percent']);
        $this->assertSame('20.0000', $reportDetails['items'][0]['financial_progress_percent']);
        $this->assertArrayNotHasKey('submitted_by', $reportDetails);
        $this->assertArrayNotHasKey('approved_by', $reportDetails);
        $this->assertArrayNotHasKey('tenant_id', $reportDetails);
        $this->assertArrayNotHasKey('workspace_id', $reportDetails);
        $replay = $actions->execute($reportPreview->public_id, $reportPreview->snapshot_hash, $context);
        $this->assertSame($submitted->result, $replay->result);
        $this->assertSame(1, DB::table('project_accounting_progress_reports')->where('id', $reportId)->count());

        $reportApproval = $actions->createPreview(
            'projects.progress_report.approve',
            ['report_id' => $reportId],
            'ai-project-progress-approve-action-0001',
            $context,
        );
        $actions->approve($reportApproval->public_id, $reportApproval->snapshot_hash, $context);
        $approvedReport = $actions->execute($reportApproval->public_id, $reportApproval->snapshot_hash, $context);
        $this->assertSame('approved', $approvedReport->result['status']);
        $this->assertDatabaseHas('project_accounting_progress_reports', [
            'id' => $reportId,
            'status' => 'approved',
            'approved_by' => $owner->getKey(),
        ]);

        $rejectedReport = $projects->submitProgressReport($workspace->getKey(), $projectId, $owner, [
            'period_start' => today()->addDays(7)->toDateString(),
            'period_end' => today()->addDays(13)->toDateString(),
            'summary' => 'گزارش نیازمند اصلاح',
            'items' => [[
                'stage_id' => $clonedStageId,
                'physical_progress_percent' => '30',
                'financial_progress_percent' => '25',
            ]],
            'idempotency_key' => 'ai-project-progress-reject-source-0001',
        ]);
        $rejectionPreview = $actions->createPreview(
            'projects.progress_report.reject',
            ['report_id' => $rejectedReport, 'reason' => 'مدارک پشتیبان پیشرفت کافی نیست.'],
            'ai-project-progress-reject-action-0001',
            $context,
        );
        $actions->approve($rejectionPreview->public_id, $rejectionPreview->snapshot_hash, $context);
        $rejected = $actions->execute($rejectionPreview->public_id, $rejectionPreview->snapshot_hash, $context);
        $this->assertSame('rejected', $rejected->result['status']);
        $this->assertDatabaseHas('project_accounting_progress_reports', [
            'id' => $rejectedReport,
            'status' => 'rejected',
            'rejection_reason' => 'مدارک پشتیبان پیشرفت کافی نیست.',
        ]);

        $cancelledRevisionId = $projects->createWbsRevision($workspace->getKey(), $projectId, $owner, [
            'reason' => 'نسخه پیش‌نویس برای لغو',
            'idempotency_key' => 'ai-project-wbs-cancel-setup-0001',
        ]);
        $cancelPreview = $actions->createPreview(
            'projects.wbs.revision.cancel',
            ['revision_id' => $cancelledRevisionId],
            'ai-project-wbs-cancel-action-0001',
            $context,
        );
        $actions->approve($cancelPreview->public_id, $cancelPreview->snapshot_hash, $context);
        $cancelled = $actions->execute($cancelPreview->public_id, $cancelPreview->snapshot_hash, $context);
        $this->assertSame('cancelled', $cancelled->result['status']);
        $this->assertDatabaseHas('project_accounting_wbs_revisions', [
            'id' => $cancelledRevisionId,
            'status' => 'cancelled',
        ]);
    }

    public function test_contract_revision_draft_and_cancellation_require_finance_permission_and_approval(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createContractingContext();
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projectId = app(ProjectAccountingService::class)->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه قرارداد آزمایشی',
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'ai-contract-project-setup-0001',
        ]);
        $contractId = (int) DB::table('project_accounting_contracts')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'counterparty_party_id' => null,
            'contract_number' => 'AI-DRAFT-REV-001',
            'contract_type' => 'main',
            'idempotency_key' => 'ai-contract-draft-setup-0001',
            'payload_hash' => hash('sha256', 'ai-contract-draft-setup'),
            'status' => 'draft',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $actions = app(ActionLifecycleService::class);
        $arguments = [
            'contract_id' => $contractId,
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'advance_percent' => '10',
            'retention_percent' => '5',
            'guarantee_amount' => '100.0000',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addYear()->toDateString(),
            'terms' => 'شرایط پیش‌نویس آزمایشی',
            'milestones' => [[
                'title' => 'مرحله اول پرداخت',
                'amount' => '300.0000',
                'planned_on' => today()->addMonth()->toDateString(),
            ]],
        ];

        $preview = $actions->createPreview(
            'projects.contract.revision.create',
            $arguments,
            'ai-contract-revision-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $preview->status);
        $this->assertSame(0, DB::table('project_accounting_contract_revisions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('contract_id', $contractId)
            ->count());

        $actions->approve($preview->public_id, $preview->snapshot_hash, $context);
        $created = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
        $this->assertSame('draft_created', $created->result['status']);
        $revisionId = (int) $created->result['record_id'];
        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'id' => $revisionId,
            'contract_id' => $contractId,
            'status' => 'draft',
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '5.0000',
        ]);
        $this->assertDatabaseHas('project_accounting_contract_milestones', [
            'contract_revision_id' => $revisionId,
            'title' => 'مرحله اول پرداخت',
            'amount' => '300.0000',
        ]);
        $replay = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
        $this->assertSame($created->result, $replay->result);
        $this->assertSame(1, DB::table('project_accounting_contract_revisions')->where('id', $revisionId)->count());

        $cancelPreview = $actions->createPreview(
            'projects.contract.revision.cancel',
            ['revision_id' => $revisionId],
            'ai-contract-revision-cancel-action-0001',
            $context,
        );
        $actions->approve($cancelPreview->public_id, $cancelPreview->snapshot_hash, $context);
        $cancelled = $actions->execute($cancelPreview->public_id, $cancelPreview->snapshot_hash, $context);
        $this->assertSame('cancelled', $cancelled->result['status']);
        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'id' => $revisionId,
            'status' => 'cancelled',
        ]);
        $this->assertNotContains('projects.contract.revision.approve', array_column(app(ToolRegistry::class)->availableTo($context), 'key'));
    }

    public function test_valuation_draft_creation_and_cancellation_never_posts_a_journal(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createContractingContext();
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه صورت‌وضعیت آزمایشی',
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'ai-valuation-project-setup-0001',
        ]);
        $contractId = (int) DB::table('project_accounting_contracts')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'counterparty_party_id' => null,
            'contract_number' => 'AI-VALUATION-001',
            'contract_type' => 'main',
            'idempotency_key' => 'ai-valuation-contract-setup-0001',
            'payload_hash' => hash('sha256', 'ai-valuation-contract-setup'),
            'status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('project_accounting_contract_revisions')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'contract_id' => $contractId,
            'revision_number' => 1,
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'advance_percent' => '0.0000',
            'retention_percent' => '0.0000',
            'guarantee_amount' => '0.0000',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addYear()->toDateString(),
            'terms' => 'نسخه مصوب تست',
            'change_summary' => null,
            'idempotency_key' => 'ai-valuation-contract-revision-0001',
            'payload_hash' => hash('sha256', 'ai-valuation-contract-revision-0001'),
            'status' => 'approved',
            'created_by' => $owner->getKey(),
            'approved_by' => $owner->getKey(),
            'approved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actions = app(ActionLifecycleService::class);
        $ledgerEntriesBeforeDraft = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $preview = $actions->createPreview(
            'projects.valuation.draft.create',
            [
                'project_id' => $projectId,
                'contract_id' => $contractId,
                'valuation_type' => 'interim',
                'period_start' => today()->toDateString(),
                'period_end' => today()->addDays(6)->toDateString(),
                'items' => [[
                    'description' => 'اجرای ردیف آزمایشی',
                    'quantity' => '1',
                    'unit_rate' => '100.0000',
                ]],
            ],
            'ai-valuation-draft-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $preview->status);
        $this->assertSame(0, DB::table('project_accounting_valuations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->count());

        $actions->approve($preview->public_id, $preview->snapshot_hash, $context);
        $created = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
        $this->assertSame('draft_created', $created->result['status']);
        $valuationId = (int) $created->result['record_id'];
        $this->assertDatabaseHas('project_accounting_valuations', [
            'id' => $valuationId,
            'status' => 'draft',
            'journal_entry_id' => null,
            'received_amount' => '0.0000',
        ]);
        $this->assertSame($ledgerEntriesBeforeDraft, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $cancelPreview = $actions->createPreview(
            'projects.valuation.draft.cancel',
            ['valuation_id' => $valuationId],
            'ai-valuation-cancel-action-0001',
            $context,
        );
        $actions->approve($cancelPreview->public_id, $cancelPreview->snapshot_hash, $context);
        $cancelled = $actions->execute($cancelPreview->public_id, $cancelPreview->snapshot_hash, $context);
        $this->assertSame('cancelled', $cancelled->result['status']);
        $this->assertDatabaseHas('project_accounting_valuations', [
            'id' => $valuationId,
            'status' => 'cancelled',
            'journal_entry_id' => null,
        ]);
    }

    public function test_project_write_tools_are_filtered_for_members_without_projects_manage(): void
    {
        [, $tenant, $workspace, $context] = $this->createContractingContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $keys = array_column(app(ToolRegistry::class)->availableTo([
            ...$context,
            'user' => $member,
        ]), 'key');

        $this->assertNotContains('projects.project.create', $keys);
        $this->assertNotContains('projects.daily_log.create', $keys);
        $this->assertNotContains('projects.stage.create', $keys);
        $this->assertNotContains('projects.stage.update', $keys);
        $this->assertNotContains('projects.wbs.revision.create', $keys);
        $this->assertNotContains('projects.wbs.revision.approve', $keys);
        $this->assertNotContains('projects.wbs.revision.cancel', $keys);
        $this->assertNotContains('projects.progress_report.submit', $keys);
        $this->assertNotContains('projects.progress_report.approve', $keys);
        $this->assertNotContains('projects.progress_report.reject', $keys);
        $this->assertNotContains('projects.contract.revision.create', $keys);
        $this->assertNotContains('projects.contract.revision.cancel', $keys);
        $this->assertNotContains('projects.valuation.draft.create', $keys);
        $this->assertNotContains('projects.valuation.draft.cancel', $keys);
        $this->assertNotContains('projects.contract.draft.create', $keys);
    }

    public function test_project_dashboard_summary_returns_portfolio_status_and_schedule_metrics(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createContractingContext();
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projects = app(ProjectAccountingService::class);

        $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه عقب‌افتاده',
            'starts_on' => today()->subDays(30)->toDateString(),
            'ends_on' => today()->subDay()->toDateString(),
            'budget_amount' => '1000.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-dashboard-overdue-0001',
        ]);
        $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه نزدیک موعد',
            'starts_on' => today()->subDay()->toDateString(),
            'ends_on' => today()->addDays(10)->toDateString(),
            'budget_amount' => '2000.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-dashboard-ending-0001',
        ]);

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('projects.dashboard.summary.read', $keys);
        $summary = app(ToolRegistry::class)->preview('projects.dashboard.summary.read', [], $context);

        $this->assertSame($workspace->name, $summary['workspace_name']);
        $this->assertSame($currency, $summary['currency']);
        $this->assertSame(2, $summary['metrics']['total_projects']);
        $this->assertTrue($summary['can_view_finance']);
        $this->assertSame([[
            'currency' => $currency,
            'project_count' => 2,
            'budget_total' => '3000.0000',
            'income_total' => '0.0000',
            'expense_total' => '0.0000',
            'profit_total' => '0.0000',
        ]], $summary['financial_summary_by_currency']);
        $this->assertFalse($summary['financial_summary_truncated']);
        $this->assertSame(1, $summary['metrics']['overdue_projects']);
        $this->assertSame(1, $summary['metrics']['ending_soon_projects']);
        $this->assertSame([['status' => 'active', 'total' => 2]], $summary['status_counts']);
        $this->assertCount(2, $summary['recent_projects']);
        $this->assertSame('پروژه نزدیک موعد', $summary['recent_projects'][0]['title']);
        $this->assertArrayNotHasKey('id', $summary['recent_projects'][0]);

        $encoded = json_encode($summary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['budget_amount', 'client_party_id', 'contractor_party_id', 'contract_amount', 'journal_entry_id', 'branch_id'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_project_dashboard_summary_only_counts_projects_in_assigned_branches(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createContractingContext();
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projects = app(ProjectAccountingService::class);
        $allowedBranch = app(CreateBranch::class)->execute($workspace, $owner, ['name' => 'شعبه مجاز پروژه']);
        $deniedBranch = app(CreateBranch::class)->execute($workspace, $owner, ['name' => 'شعبه محرمانه پروژه']);

        $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه شعبه مجاز',
            'branch_id' => $allowedBranch->getKey(),
            'budget_amount' => '100.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-dashboard-allowed-0001',
        ]);
        $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه شعبه غیرمجاز',
            'branch_id' => $deniedBranch->getKey(),
            'budget_amount' => '900.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-dashboard-denied-0001',
        ]);

        $reader = User::factory()->create();
        $roleKey = 'project-dashboard-reader-'.$reader->getKey();
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مشاهده‌گر داشبورد پروژه',
            'permissions' => json_encode(['projects.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $allowedBranch->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $readerContext = [...$ownerContext, 'user' => $reader];
        $keys = array_column(app(ToolRegistry::class)->availableTo($readerContext), 'key');
        $this->assertContains('projects.dashboard.summary.read', $keys);

        $summary = app(ToolRegistry::class)->preview('projects.dashboard.summary.read', [], $readerContext);
        $this->assertSame(1, $summary['metrics']['total_projects']);
        $this->assertSame('پروژه شعبه مجاز', $summary['recent_projects'][0]['title']);
        $this->assertFalse($summary['can_view_finance']);
        $this->assertSame([], $summary['financial_summary_by_currency']);
        $this->assertFalse($summary['financial_summary_truncated']);
        $this->assertStringNotContainsString(
            'پروژه شعبه غیرمجاز',
            json_encode($summary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
        $financeReader = User::factory()->create();
        $financeRoleKey = 'project-dashboard-finance-reader-'.$financeReader->getKey();
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $financeRoleKey,
            'name' => 'مشاهده‌گر مالی شعبه پروژه',
            'permissions' => json_encode(['projects.view', 'finance.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tenant->users()->attach($financeReader->getKey(), ['role' => 'member']);
        $workspace->users()->attach($financeReader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $financeRoleKey,
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $allowedBranch->getKey(),
            'user_id' => $financeReader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $financeContext = [...$ownerContext, 'user' => $financeReader];
        $financeSummary = app(ToolRegistry::class)->preview(
            'projects.dashboard.summary.read',
            [],
            $financeContext,
        );

        $this->assertTrue($financeSummary['can_view_finance']);
        $this->assertSame(1, count($financeSummary['financial_summary_by_currency']));
        $this->assertSame('100.0000', $financeSummary['financial_summary_by_currency'][0]['budget_total']);
        $this->assertSame(1, $financeSummary['financial_summary_by_currency'][0]['project_count']);
        $this->assertStringNotContainsString(
            '900.0000',
            json_encode($financeSummary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
    }

    /** @return array{0: User, 1: object, 2: object, 3: array<string, mixed>} */
    private function createContractingContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری پروژه', 'workspace_profile' => 'contracting.company'],
            ['name' => 'سازمان پروژه', 'contracting_type' => 'company'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
            ],
        ];
    }

    public function test_daily_log_write_requires_explicit_approval_and_replays_idempotently(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createContractingContext();
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projectId = app(ProjectAccountingService::class)->createProject(
            $workspace->getKey(),
            $owner,
            [
                'title' => 'پروژه ثبت گزارش روزانه با دستیار',
                'budget_amount' => '0.0000',
                'currency' => $currency,
                'idempotency_key' => 'ai-daily-log-project-setup-0001',
            ],
        );

        $arguments = [
            'project_id' => $projectId,
            'log_date' => today()->toDateString(),
            'work_description' => 'اجرای عملیات بتن‌ریزی در بخش جنوبی پروژه',
            'issues' => 'تأخیر کوتاه در تحویل مصالح',
            'weather' => 'آفتابی',
            'workforce_count' => 14,
        ];
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'projects.daily_log.create',
            $arguments,
            'ai-daily-log-action-idempotency-0001',
            $context,
        );
        $duplicatePreview = $actions->createPreview(
            'projects.daily_log.create',
            $arguments,
            'ai-daily-log-action-idempotency-0001',
            $context,
        );

        $this->assertSame($preview->public_id, $duplicatePreview->public_id);
        $this->assertSame('pending_approval', $preview->status);
        $this->assertSame('projects.daily_log.create', $preview->preview['operation']);
        $this->assertSame(0, DB::table('project_accounting_daily_logs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->count());

        try {
            $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
            $this->fail('A pending daily-log action must not execute before explicit approval.');
        } catch (ValidationException) {
            $this->assertSame(
                'pending_approval',
                $actions->find($preview->public_id, $context)->status,
            );
        }

        $approved = $actions->approve(
            $preview->public_id,
            $preview->snapshot_hash,
            $context,
        );
        $this->assertSame('approved', $approved->status);
        $this->assertSame($owner->getKey(), $approved->approved_by_user_id);

        $completed = $actions->execute(
            $preview->public_id,
            $preview->snapshot_hash,
            $context,
        );
        $this->assertSame('completed', $completed->status);
        $this->assertSame('daily_log', $completed->result['kind']);
        $this->assertSame('created', $completed->result['status']);
        $this->assertGreaterThan(0, $completed->result['record_id']);

        $this->assertDatabaseHas('project_accounting_daily_logs', [
            'id' => $completed->result['record_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'log_date' => $arguments['log_date'],
            'work_description' => $arguments['work_description'],
            'issues' => $arguments['issues'],
            'weather' => $arguments['weather'],
            'workforce_count' => 14,
            'created_by' => $owner->getKey(),
            'idempotency_key' => 'ai-action:'.$preview->public_id,
        ]);

        $replayed = $actions->execute(
            $preview->public_id,
            $preview->snapshot_hash,
            $context,
        );
        $this->assertSame($completed->result, $replayed->result);
        $this->assertSame(1, DB::table('project_accounting_daily_logs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->count());
    }

    public function test_wbs_revision_creation_requires_explicit_approval_and_replays_idempotently(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createContractingContext();
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projectId = app(ProjectAccountingService::class)->createProject(
            $workspace->getKey(),
            $owner,
            [
                'title' => 'پروژه ایجاد نسخه ساختار شکست',
                'budget_amount' => '0.0000',
                'currency' => $currency,
                'idempotency_key' => 'ai-wbs-revision-project-setup-0001',
            ],
        );

        $arguments = [
            'project_id' => $projectId,
            'reason' => 'بازنگری ترتیب مراحل و برنامه اجرایی پروژه',
        ];
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'projects.wbs.revision.create',
            $arguments,
            'ai-wbs-revision-action-idempotency-0001',
            $context,
        );
        $duplicatePreview = $actions->createPreview(
            'projects.wbs.revision.create',
            $arguments,
            'ai-wbs-revision-action-idempotency-0001',
            $context,
        );

        $this->assertSame($preview->public_id, $duplicatePreview->public_id);
        $this->assertSame('pending_approval', $preview->status);
        $this->assertSame('projects.wbs.revision.create', $preview->preview['operation']);
        $this->assertSame(0, DB::table('project_accounting_wbs_revisions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->count());

        try {
            $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
            $this->fail('A pending WBS revision action must not execute before explicit approval.');
        } catch (ValidationException) {
            $this->assertSame(
                'pending_approval',
                $actions->find($preview->public_id, $context)->status,
            );
        }

        $approved = $actions->approve(
            $preview->public_id,
            $preview->snapshot_hash,
            $context,
        );
        $this->assertSame('approved', $approved->status);
        $this->assertSame($owner->getKey(), $approved->approved_by_user_id);

        $completed = $actions->execute(
            $preview->public_id,
            $preview->snapshot_hash,
            $context,
        );
        $this->assertSame('completed', $completed->status);
        $this->assertSame('wbs_revision', $completed->result['kind']);
        $this->assertSame('draft_created', $completed->result['status']);
        $this->assertGreaterThan(0, $completed->result['record_id']);

        $this->assertDatabaseHas('project_accounting_wbs_revisions', [
            'id' => $completed->result['record_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'revision_number' => 1,
            'status' => 'draft',
            'change_reason' => $arguments['reason'],
            'created_by' => $owner->getKey(),
            'idempotency_key' => 'ai-action:'.$preview->public_id,
        ]);

        $replayed = $actions->execute(
            $preview->public_id,
            $preview->snapshot_hash,
            $context,
        );
        $this->assertSame($completed->result, $replayed->result);
        $this->assertSame(1, DB::table('project_accounting_wbs_revisions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->count());
    }
}
