<?php

namespace Tests\Feature\Financial;

use App\Models\AuditEvent;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\FinancialCategory;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\ListWorkspaceBudgets;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinancialBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_budget_actual_uses_expenses_and_subtracts_reversals(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه روزانه',
        );
        $budget = app(CreateFinancialBudget::class)->execute(
            $workspace,
            $owner,
            $this->budgetData($category, $branch),
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('expense', $account, $category, $branch, '100.0000'),
        );
        $reversedExpense = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('expense', $account, $category, $branch, '20.0000'),
        );
        app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $reversedExpense,
            $owner,
            'اصلاح هزینه',
        );

        $budgets = app(ListWorkspaceBudgets::class)->execute($workspace, $owner);
        $listedBudget = collect($budgets)->firstWhere('id', $budget->id);

        $this->assertNotNull($listedBudget);
        $this->assertSame('300.0000', $listedBudget['targetAmount']);

        $createdEvent = AuditEvent::query()
            ->where('event_key', 'financial.budget.created')
            ->where('subject_id', $budget->getKey())
            ->firstOrFail();
        $this->assertSame('financial_budget', $createdEvent->subject_type);
        $this->assertSame('USD', $createdEvent->metadata['currency']);
        $this->assertSame($budget->starts_on->toDateString(), $createdEvent->metadata['starts_on']);
        $this->assertSame($budget->ends_on->toDateString(), $createdEvent->metadata['ends_on']);
        $this->assertTrue($createdEvent->metadata['branch_scoped']);
        $encodedBudgetAudit = json_encode($createdEvent->metadata, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('300.0000', $encodedBudgetAudit);
        $this->assertStringNotContainsString('بودجه ماهانه', $encodedBudgetAudit);
        $this->assertEquals(100, (float) $listedBudget['actualAmount']);
        $this->assertDatabaseHas('financial_budgets', [
            'id' => $budget->id,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'category_id' => $category->id,
        ]);
    }

    public function test_owner_can_view_and_create_a_budget_through_workspace_routes(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه اینترنت',
        );

        $this->actingAs($owner)
            ->get(route('workspaces.budgets.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/budgets/index')
                ->where('workspace.id', $workspace->id)
                ->has('categories', 1)
                ->has('budgets', 0)
            );

        $this->post(route('workspaces.budgets.store', $workspace), $this->budgetData($category, $branch))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('financial_budgets', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'category_id' => $category->id,
            'currency' => 'USD',
        ]);
    }

    public function test_budget_can_be_archived_without_losing_actuals_and_reactivation_checks_overlap(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه دوره',
        );
        $data = $this->budgetData($category, $branch);
        $budget = app(CreateFinancialBudget::class)->execute($workspace, $owner, $data);

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('expense', $account, $category, $branch, '75.0000'),
        );

        $this->actingAs($owner)
            ->patch(route('workspaces.budgets.status', [$workspace, $budget]), [
                'is_active' => false,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('financial_budgets', [
            'id' => $budget->id,
            'is_active' => false,
        ]);
        app(CurrentTenant::class)->set($tenant);

        $statusEvent = AuditEvent::query()
            ->where('event_key', 'financial.budget.status_changed')
            ->where('subject_id', $budget->getKey())
            ->firstOrFail();
        $this->assertTrue($statusEvent->metadata['before']);
        $this->assertFalse($statusEvent->metadata['after']);

        $archived = collect(app(ListWorkspaceBudgets::class)->execute($workspace, $owner))
            ->firstWhere('id', $budget->id);
        $this->assertNotNull($archived);
        $this->assertFalse($archived['isActive']);
        $this->assertEquals(75, (float) $archived['actualAmount']);

        $replacement = app(CreateFinancialBudget::class)->execute(
            $workspace,
            $owner,
            [
                ...$data,
                'name' => 'بودجه جایگزین',
            ],
        );
        $this->assertDatabaseHas('financial_budgets', [
            'id' => $replacement->id,
            'is_active' => true,
        ]);

        $this->patch(route('workspaces.budgets.status', [$workspace, $budget]), [
            'is_active' => true,
        ])->assertRedirect()->assertSessionHasErrors('is_active');

        $this->assertDatabaseHas('financial_budgets', [
            'id' => $budget->id,
            'is_active' => false,
        ]);
    }

    public function test_overlapping_active_budgets_for_the_same_scope_are_rejected(): void
    {
        [$owner, , $workspace, $branch] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه',
        );

        app(CreateFinancialBudget::class)->execute(
            $workspace,
            $owner,
            $this->budgetData($category, $branch),
        );

        $this->expectException(ValidationException::class);

        app(CreateFinancialBudget::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->budgetData($category, $branch),
                'starts_on' => now()->addDay()->toDateString(),
            ],
        );
    }

    /**
     * @return array{0: User, 1: \App\Models\Tenant, 2: Workspace, 3: \App\Models\Branch, 4: FinancialAccount}
     */
    private function createFinancialWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->id,
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'کسب‌وکار بودجه'],
            [
                'name' => 'سازمان بودجه',
                'business_type' => 'retail',
            ],
        );
        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه بودجه',
                'code' => 'BUDGET',
                'is_main' => true,
            ],
        );
        $account = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق بودجه',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $branch->id,
            ],
        );

        return [$owner, $tenant, $workspace, $branch, $account];
    }

    private function budgetData(FinancialCategory $category, \App\Models\Branch $branch): array
    {
        return [
            'name' => 'بودجه ماهانه',
            'category_id' => $category->id,
            'target_amount' => '300.0000',
            'currency' => 'USD',
            'starts_on' => now()->subDay()->toDateString(),
            'ends_on' => now()->addDays(30)->toDateString(),
            'branch_id' => $branch->id,
        ];
    }

    private function transactionData(
        string $type,
        FinancialAccount $account,
        FinancialCategory $category,
        \App\Models\Branch $branch,
        string $amount,
    ): array {
        return [
            'type' => $type,
            'amount' => $amount,
            'currency' => $account->currency,
            'financial_account_id' => $account->id,
            'destination_account_id' => null,
            'category_id' => $category->id,
            'cost_center_id' => null,
            'branch_id' => $branch->id,
            'description' => 'آزمون بودجه',
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ];
    }
}
