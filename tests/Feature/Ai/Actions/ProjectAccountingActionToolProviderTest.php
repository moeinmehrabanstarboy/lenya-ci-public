<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\ProjectAccountingActionToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
