<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialBudgetReadToolTest extends TestCase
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

    public function test_financial_budget_read_tool_uses_the_existing_report_service_without_mutating_data(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه زیرساخت',
        );
        $budget = app(CreateFinancialBudget::class)->execute(
            $workspace,
            $owner,
            [
                'category_id' => $category->getKey(),
                'name' => 'بودجه زیرساخت',
                'target_amount' => '250.0000',
                'currency' => 'USD',
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-12-31',
            ],
        );

        $before = $workspace->branches()->count();
        $result = app(ToolRegistry::class)->preview(
            'finance.budgets.read',
            [],
            $context,
        );

        $this->assertSame(1, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertCount(1, $result['budgets']);
        $this->assertSame($budget->getKey(), $result['budgets'][0]['id']);
        $this->assertSame('250.0000', $result['budgets'][0]['targetAmount']);
        $this->assertSame('0.0000', $result['budgets'][0]['actualAmount']);
        $this->assertSame('همه شعب', $result['budgets'][0]['branchName']);
        $this->assertSame($before, $workspace->branches()->count());
        $this->assertDatabaseHas('financial_budgets', [
            'id' => $budget->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
    }

    public function test_user_without_finance_view_cannot_read_workspace_budgets(): void
    {
        [, $tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'budget-reader-denied',
        ];

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview(
            'finance.budgets.read',
            [],
            $context,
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
            ['name' => 'فضای کاری بودجه AI'],
            [
                'name' => 'سازمان بودجه AI',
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
                'request_id' => 'budget-owner-request',
            ],
        ];
    }
}
