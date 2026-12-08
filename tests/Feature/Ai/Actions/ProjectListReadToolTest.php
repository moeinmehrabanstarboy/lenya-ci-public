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
use Illuminate\Support\Facades\DB;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'code' => 'AI-READ-PRJ-001',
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
        $this->assertSame('AI-READ-PRJ-001', $project['code']);
        $this->assertSame('پروژه آزمایشی خواندن دستیار', $project['title']);
        $this->assertSame('کارفرمای تست ابزار پروژه', $project['client_name']);
        $this->assertArrayNotHasKey('budget_amount', $project);
        $this->assertArrayNotHasKey('currency', $project);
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

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای پروژه‌های AI'],
            ['name' => 'سازمان پروژه‌های AI', 'business_type' => 'retail'],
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
}
