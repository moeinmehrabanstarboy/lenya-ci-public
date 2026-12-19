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
            'projects.wbs.revision.create',
            'projects.contract.draft.create',
        ], $keys);
        $registryKeys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('projects.project.create', $registryKeys);
        $this->assertContains('projects.contract.draft.create', $registryKeys);
        foreach ($definitions as $definition) {
            $this->assertSame(['projects.manage'], $definition['permissions']);
            $this->assertSame('medium', $definition['risk']);
            $this->assertTrue($definition['requires_approval']);
        }

        $projectPreview = app(ToolRegistry::class)->preview('projects.project.create', [
            'title' => 'پروژه آزمایشی',
        ], $context);
        $this->assertSame($workspace->name, $projectPreview['workspace_name']);
        $this->assertSame('پروژه آزمایشی', $projectPreview['project']['title']);
        $this->assertNotSame('', $projectPreview['summary']);

        $logPreview = app(ToolRegistry::class)->preview('projects.daily_log.create', [
            'project_id' => 1,
            'log_date' => '2027-01-02',
            'work_description' => 'اجرای عملیات آزمایشی',
        ], $context);
        $this->assertSame('projects.daily_log.create', $logPreview['operation']);

        $wbsRevisionPreview = app(ToolRegistry::class)->preview('projects.wbs.revision.create', [
            'project_id' => 1,
            'reason' => 'بازنگری برنامه زمان‌بندی و توالی اجرا',
        ], $context);
        $this->assertSame('projects.wbs.revision.create', $wbsRevisionPreview['operation']);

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
        $this->assertSame(0, DB::table('project_accounting_wbs_revisions')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('project_accounting_daily_logs')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('ai_action_runs')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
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
        $this->assertNotContains('projects.wbs.revision.create', $keys);
        $this->assertNotContains('projects.stage.create', $keys);
        $this->assertNotContains('projects.contract.draft.create', $keys);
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
}
