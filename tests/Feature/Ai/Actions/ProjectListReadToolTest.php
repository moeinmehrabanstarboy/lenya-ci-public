<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectListReadToolTest extends TestCase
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

    public function test_project_list_reads_the_existing_scoped_service_without_financial_fields(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $owner = $context['user'];
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $clientId = app(SharedOperationsService::class)->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای تست ابزار پروژه',
            'type' => 'customer',
        ]);
        $projectId = app(ProjectAccountingService::class)->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه آزمایشی خواندن دستیار',
            'client_party_id' => $clientId,
            'budget_amount' => '2500.0000',
            'currency' => $currency,
            'idempotency_key' => 'ai-project-reader-create-0001',
        ]);

        $result = app(ToolRegistry::class)->preview('projects.list.read', [], $context);
        $project = $result['projects'][0] ?? [];

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(1, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertSame($projectId, $project['id']);
        $this->assertSame('PRJ-01', $project['code']);
        $this->assertSame('پروژه آزمایشی خواندن دستیار', $project['title']);
        $this->assertSame('کارفرمای تست ابزار پروژه', $project['client_name']);
        $this->assertArrayNotHasKey('budget_amount', $project);
        $this->assertArrayNotHasKey('currency', $project);

        $details = app(ToolRegistry::class)->preview('projects.project.details.read', [
            'project_id' => $projectId,
        ], $context);

        $this->assertSame('PRJ-01', $details['project']['code']);
        $this->assertSame('پروژه آزمایشی خواندن دستیار', $details['project']['title']);
        $this->assertSame('0.0000', $details['progress']['physical']);
        $this->assertFalse($details['schedule']['is_delayed']);
        $this->assertSame([], $details['stages']);
        $this->assertArrayNotHasKey('financial', $details);
        $this->assertArrayNotHasKey('contracts', $details);
        $this->assertArrayNotHasKey('documents', $details);
    }

    public function test_project_operational_reads_are_bounded_and_exclude_storage_and_actor_identifiers(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $owner = $context['user'];
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projects = app(ProjectAccountingService::class);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه جامع خواندن دستیار',
            'budget_amount' => '2500.0000',
            'currency' => $currency,
            'idempotency_key' => 'ai-project-intelligence-create-0001',
        ]);
        $stageId = $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'title' => 'مرحله اجرایی',
            'weight_percent' => '100',
            'budget_amount' => '0',
            'idempotency_key' => 'ai-project-intelligence-stage-0001',
        ]);
        $stage = DB::table('project_accounting_stages')->where('id', $stageId)->first();
        $now = now();

        $reportId = (int) DB::table('project_accounting_progress_reports')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'wbs_revision_id' => $stage->wbs_revision_id,
            'report_number' => 'AI-PROGRESS-001',
            'period_start' => today()->toDateString(),
            'period_end' => today()->toDateString(),
            'summary' => 'گزارش پیشرفت آزمایشی',
            'status' => 'submitted',
            'weighted_physical_progress' => '25.0000',
            'weighted_financial_progress' => '20.0000',
            'idempotency_key' => 'ai-project-intelligence-report-0001',
            'payload_hash' => hash('sha256', 'ai-project-intelligence-report-0001'),
            'submitted_by' => $owner->getKey(),
            'submitted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('project_accounting_progress_items')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'wbs_revision_id' => $stage->wbs_revision_id,
            'progress_report_id' => $reportId,
            'stage_id' => $stageId,
            'physical_progress_percent' => '25.0000',
            'financial_progress_percent' => '20.0000',
            'notes' => 'اجرای مرحله مطابق برنامه',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('project_accounting_daily_logs')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'stage_id' => $stageId,
            'log_date' => today()->toDateString(),
            'work_description' => 'اجرای بتن‌ریزی آزمایشی',
            'issues' => 'بدون مانع ثبت‌شده',
            'weather' => 'آفتابی',
            'workforce_count' => 8,
            'idempotency_key' => 'ai-project-intelligence-log-0001',
            'payload_hash' => hash('sha256', 'ai-project-intelligence-log-0001'),
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('project_accounting_documents')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'progress_report_id' => $reportId,
            'disk' => 'private',
            'path' => 'private/project/report/original.pdf',
            'original_name' => 'گزارش پیشرفت.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
            'sha256' => hash('sha256', 'private-document-test'),
            'uploaded_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $contractId = (int) DB::table('project_accounting_contracts')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'counterparty_party_id' => null,
            'contract_number' => 'AI-CONTRACT-001',
            'contract_type' => 'main',
            'idempotency_key' => 'ai-project-intelligence-contract-0001',
            'payload_hash' => hash('sha256', 'ai-project-intelligence-contract-0001'),
            'status' => 'draft',
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $contractRevisionId = (int) DB::table('project_accounting_contract_revisions')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'contract_id' => $contractId,
            'revision_number' => 1,
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '5.0000',
            'guarantee_amount' => '100.0000',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addYear()->toDateString(),
            'terms' => 'شرایط محرمانه قرارداد نباید در خروجی خواندن مدل ظاهر شود.',
            'change_summary' => 'پیش‌نویس اولیه',
            'idempotency_key' => 'ai-project-intelligence-contract-revision-0001',
            'payload_hash' => hash('sha256', 'ai-project-intelligence-contract-revision-0001'),
            'status' => 'draft',
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('project_accounting_valuations')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'contract_id' => $contractId,
            'contract_revision_id' => $contractRevisionId,
            'valuation_number' => 'AI-VALUATION-001',
            'valuation_type' => 'interim',
            'period_start' => today()->toDateString(),
            'period_end' => today()->toDateString(),
            'currency' => $currency,
            'gross_amount' => '300.0000',
            'advance_recovery' => '0.0000',
            'retention_amount' => '15.0000',
            'deductions_amount' => '0.0000',
            'net_amount' => '285.0000',
            'status' => 'draft',
            'received_amount' => '0.0000',
            'idempotency_key' => 'ai-project-intelligence-valuation-0001',
            'payload_hash' => hash('sha256', 'ai-project-intelligence-valuation-0001'),
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $wbs = app(ToolRegistry::class)->preview('projects.wbs.read', [
            'project_id' => $projectId,
        ], $context);
        $this->assertSame(1, $wbs['revision_total']);
        $this->assertSame('مرحله اجرایی', $wbs['stages'][0]['title']);
        $this->assertArrayNotHasKey('id', $wbs['stages'][0]);
        $this->assertArrayNotHasKey('budget_amount', $wbs['stages'][0]);

        $dailyLogs = app(ToolRegistry::class)->preview('projects.daily.logs.read', [
            'project_id' => $projectId,
            'limit' => 1,
        ], $context);
        $this->assertSame(1, $dailyLogs['total']);
        $this->assertSame('اجرای بتن‌ریزی آزمایشی', $dailyLogs['logs'][0]['work_description']);
        $this->assertArrayNotHasKey('created_by', $dailyLogs['logs'][0]);

        $reports = app(ToolRegistry::class)->preview('projects.progress.reports.read', [
            'project_id' => $projectId,
        ], $context);
        $this->assertSame(1, $reports['total']);
        $this->assertSame('AI-PROGRESS-001', $reports['reports'][0]['report_number']);
        $this->assertArrayNotHasKey('submitted_by', $reports['reports'][0]);

        $reportDetails = app(ToolRegistry::class)->preview('projects.progress.report.details.read', [
            'project_id' => $projectId,
            'report_id' => $reportId,
        ], $context);
        $this->assertSame('AI-PROGRESS-001', $reportDetails['report']['report_number']);
        $this->assertSame('25.0000', $reportDetails['report']['physical_progress_percent']);
        $this->assertSame('20.0000', $reportDetails['report']['financial_progress_percent']);
        $this->assertSame(1, $reportDetails['item_total']);
        $this->assertFalse($reportDetails['items_truncated']);
        $this->assertSame('WBS-01', $reportDetails['items'][0]['stage_code']);
        $this->assertSame('اجرای مرحله مطابق برنامه', $reportDetails['items'][0]['notes']);
        $this->assertArrayNotHasKey('stage_id', $reportDetails['items'][0]);

        $contracts = app(ToolRegistry::class)->preview('projects.contracts.read', [
            'project_id' => $projectId,
        ], $context);
        $this->assertSame('AI-CONTRACT-001', $contracts['contracts'][0]['contract_number']);
        $this->assertSame('1000.0000', $contracts['contracts'][0]['latest_revision']['contract_amount']);
        $this->assertArrayNotHasKey('terms', $contracts['contracts'][0]['latest_revision']);

        $valuations = app(ToolRegistry::class)->preview('projects.valuations.read', [
            'project_id' => $projectId,
        ], $context);
        $this->assertSame('AI-VALUATION-001', $valuations['valuations'][0]['valuation_number']);
        $this->assertArrayNotHasKey('journal_entry_id', $valuations['valuations'][0]);

        $documents = app(ToolRegistry::class)->preview('projects.documents.read', [
            'project_id' => $projectId,
        ], $context);
        $this->assertSame('گزارش پیشرفت.pdf', $documents['documents'][0]['name']);
        $this->assertArrayNotHasKey('path', $documents['documents'][0]);
        $this->assertArrayNotHasKey('disk', $documents['documents'][0]);
        $this->assertArrayNotHasKey('sha256', $documents['documents'][0]);
        $this->assertArrayNotHasKey('uploaded_by', $documents['documents'][0]);
    }

    public function test_user_without_tenant_membership_cannot_use_project_list_tool(): void
    {
        [$tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'project-reader-denied',
        ];

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('projects.list.read', [], $context);
    }

    public function test_user_without_tenant_membership_cannot_read_project_details(): void
    {
        [$tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'project-detail-reader-denied',
        ];

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('projects.project.details.read', [
            'project_id' => 1,
        ], $context);
    }

    public function test_user_without_tenant_membership_cannot_read_project_progress_report_details(): void
    {
        [$tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'project-progress-report-reader-denied',
        ];

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('projects.progress.report.details.read', [
            'project_id' => 1,
            'report_id' => 1,
        ], $context);
    }

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای پروژه‌های AI', 'workspace_profile' => 'contracting.company'],
            ['name' => 'سازمان پروژه‌های AI', 'contracting_type' => 'company'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'project-owner-request',
            ],
        ];
    }

    public function test_user_without_tenant_membership_cannot_read_project_daily_logs(): void
    {
        [$tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'project-daily-log-reader-denied',
        ];

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('projects.daily.logs.read', [
            'project_id' => 1,
        ], $context);
    }
}
