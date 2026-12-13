<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectCreateToolTest extends TestCase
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

    public function test_project_creation_is_previewed_and_only_executed_after_approval(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $arguments = [
            'title' => 'پروژه آزمایشی از مسیر اکشن',
        ];
        $actions = app(ActionLifecycleService::class);

        $preview = $actions->createPreview(
            'projects.project.create',
            $arguments,
            'project-create-action-idempotency-01',
            $context,
        );

        $this->assertSame('pending_approval', $preview->status);
        $this->assertSame('تولید خودکار پس از تأیید', $preview->preview['project']['code']);
        $this->assertDatabaseMissing('project_accounting_projects', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'PRJ-01',
        ]);

        $approved = $actions->approve($preview->public_id, $preview->snapshot_hash, $context);
        $this->assertSame('approved', $approved->status);

        $completed = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
        $this->assertSame('completed', $completed->status);
        $this->assertSame('active', $completed->result['status']);
        $this->assertSame('PRJ-01', $completed->result['code']);
        $this->assertGreaterThan(0, $completed->result['project_id']);

        $this->assertDatabaseHas('project_accounting_projects', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $completed->result['project_id'],
            'code' => 'PRJ-01',
            'budget_amount' => '0.0000',
        ]);

        $replayed = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
        $this->assertSame($completed->result['project_id'], $replayed->result['project_id']);
        $this->assertSame(1, DB::table('project_accounting_projects')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', 'PRJ-01')
            ->count());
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
            ['name' => 'فضای پروژه اکشن AI', 'workspace_profile' => 'contracting.company'],
            ['name' => 'سازمان پروژه اکشن AI', 'contracting_type' => 'company'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'project-create-action-request',
            ],
        ];
    }
}
