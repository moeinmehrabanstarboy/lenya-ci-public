<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\ActionsToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WorkspaceOperationalReadToolsTest extends TestCase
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

    public function test_inventory_and_tax_submission_reads_use_the_active_workspace_scope(): void
    {
        [, , $workspace, $context] = $this->createBusinessContext();
        $registry = app(ToolRegistry::class);

        $available = array_column($registry->availableTo($context), 'key');

        $this->assertContains('store.inventory.read', $available);
        $this->assertContains('operations.inventory.read', $available);
        $this->assertContains('workspace.tax.submissions.read', $available);
        $this->assertContains('workspace.payroll.runs.read', $available);

        $inventory = $registry->preview('store.inventory.read', [], $context);
        $this->assertSame($workspace->name, $inventory['workspace_name']);
        $this->assertSame([], $inventory['warehouses']);
        $this->assertSame([], $inventory['balances']);
        $this->assertSame(0, $inventory['total_stock_lines']);

        $taxSubmissions = $registry->preview('workspace.tax.submissions.read', [], $context);
        $this->assertSame($workspace->name, $taxSubmissions['workspace_name']);
        $this->assertSame(0, $taxSubmissions['total']);
        $this->assertSame([], $taxSubmissions['by_status']);
        $this->assertSame([], $taxSubmissions['recent_submissions']);

        $payrollRuns = $registry->preview('workspace.payroll.runs.read', [], $context);
        $this->assertSame($workspace->name, $payrollRuns['workspace_name']);
        $this->assertSame(0, $payrollRuns['total']);
        $this->assertSame([], $payrollRuns['status_counts']);
        $this->assertSame([], $payrollRuns['recent_runs']);
    }

    public function test_core_provider_only_exposes_tools_with_a_trusted_active_workspace_scope(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessContext();
        $provider = app(ActionsToolProvider::class);

        $trustedCoreContext = [
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'request_id' => 'trusted-core-provider-context',
        ];

        $visibleKeys = array_column($provider->definitions($trustedCoreContext), 'key');

        $this->assertContains('store.inventory.read', $visibleKeys);
        $this->assertContains('workspace.tax.submissions.read', $visibleKeys);
        $this->assertContains('workspace.payroll.runs.read', $visibleKeys);

        $this->assertSame([], $provider->definitions([
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
        ]));

        $outsider = User::factory()->create();

        $this->assertSame([], $provider->definitions([
            'user_id' => (int) $outsider->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
        ]));

        $this->assertSame([], $provider->definitions([
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey() + 9999,
        ]));
    }

    public function test_read_tools_fail_closed_without_an_active_tenant_and_workspace_membership(): void
    {
        [, $tenant, $workspace] = $this->createBusinessContext();
        $outsider = User::factory()->create();
        $untrustedMembershipContext = [
            'user' => $outsider,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'test-untrusted-ai-tool-context',
        ];

        $this->expectException(AuthorizationException::class);

        app(ToolRegistry::class)->preview(
            'store.inventory.read',
            [],
            $untrustedMembershipContext,
        );
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ابزارهای خواندنی'],
            [
                'name' => 'سازمان ابزارهای خواندنی',
                'business_type' => 'retail',
            ],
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
                'request_id' => 'test-operational-read-tools',
            ],
        ];
    }
}
