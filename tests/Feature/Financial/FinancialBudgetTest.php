<?php

namespace Tests\Feature\Financial;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\LedgerEntry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\EnsureDefaultFinancialCategories;
use App\Services\Financial\ListWorkspaceBudgets;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Financial\SetFinancialReferenceStatus;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinancialBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_workspace_categories_cannot_be_deactivated(): void
    {
        [$owner, , $workspace] = $this->createFinancialWorkspace();

        app(EnsureDefaultFinancialCategories::class)->execute($workspace);

        $category = FinancialCategory::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('template_key', 'expense-home')
            ->firstOrFail();

        try {
            app(SetFinancialReferenceStatus::class)->setCategoryStatus(
                $workspace,
                $category,
                $owner,
                false,
            );
            $this->fail('A system default category must remain active.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('category', $exception->errors());
        }

        $this->assertTrue($category->fresh()->is_active);
    }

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

        app(ChartOfAccounts::class)->ensure($workspace, $owner);
        $cashChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->firstOrFail();
        $expenseChart = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_category_id', $category->getKey())
            ->firstOrFail();
        $journalPoster = app(PostFinancialJournalEntry::class);

        // A debit to an expense category increases actual expense.
        $journalPoster->execute($workspace, $owner, [
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
            'description' => 'هزینه ثبت‌شده با ژورنال',
            'idempotency_key' => 'budget-journal-expense-0001',
            'lines' => [
                ['chart_account_id' => $expenseChart->id, 'side' => 'debit', 'amount' => '30.0000'],
                ['chart_account_id' => $cashChart->id, 'side' => 'credit', 'amount' => '30.0000'],
            ],
        ]);

        // A credit to an expense category reduces actual expense.
        $journalPoster->execute($workspace, $owner, [
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
            'description' => 'تعدیل بستانکار هزینه',
            'idempotency_key' => 'budget-journal-expense-0002',
            'lines' => [
                ['chart_account_id' => $cashChart->id, 'side' => 'debit', 'amount' => '10.0000'],
                ['chart_account_id' => $expenseChart->id, 'side' => 'credit', 'amount' => '10.0000'],
            ],
        ]);

        // Reversing a journal must undo the exact category-side contribution.
        $reversedJournalId = $journalPoster->execute($workspace, $owner, [
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
            'description' => 'ژورنال هزینه قابل برگشت',
            'idempotency_key' => 'budget-journal-expense-0003',
            'lines' => [
                ['chart_account_id' => $expenseChart->id, 'side' => 'debit', 'amount' => '5.0000'],
                ['chart_account_id' => $cashChart->id, 'side' => 'credit', 'amount' => '5.0000'],
            ],
        ]);
        app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            LedgerEntry::query()->findOrFail($reversedJournalId),
            $owner,
            'برگشت ژورنال بودجه',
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
        $this->assertEquals(120, (float) $listedBudget['actualAmount']);
        $this->assertDatabaseHas('financial_budgets', [
            'id' => $budget->id,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'category_id' => $category->id,
        ]);
    }

    public function test_budget_form_uses_organization_local_date(): void
    {
        Carbon::setTestNow(
            Carbon::parse('2026-12-06 21:00:00', 'UTC'),
        );

        try {
            [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();

            DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['timezone' => 'Asia/Tehran']);

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->get(route('workspaces.budgets.index', $workspace))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('workspaces/budgets/index')
                    ->where('today', '2026-12-07'));
        } finally {
            Carbon::setTestNow();
        }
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
                ->where('categories', fn ($categories) => collect($categories)->contains(
                    fn ($item) => (int) $item['id'] === (int) $category->getKey(),
                ))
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

    public function test_branch_finance_member_only_sees_and_manages_budgets_for_assigned_branch(): void
    {
        [$owner, $tenant, $workspace, $mainBranch] = $this->createFinancialWorkspace();
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم بودجه',
            'code' => 'BUDGET-SECOND',
            'is_main' => false,
        ]);

        app(CurrentTenant::class)->set($tenant);

        app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب ارزی شعبه دوم',
            'type' => 'bank',
            'currency' => 'EUR',
            'branch_id' => $otherBranch->getKey(),
        ]);
        app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب مشترک سازمان',
            'type' => 'bank',
            'currency' => 'GBP',
            'branch_id' => null,
        ]);

        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه شعب',
        );

        $mainBudget = app(CreateFinancialBudget::class)->execute(
            $workspace,
            $owner,
            $this->budgetData($category, $mainBranch),
        );
        $otherBudget = app(CreateFinancialBudget::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->budgetData($category, $mainBranch),
                'name' => 'بودجه شعبه دوم',
                'branch_id' => $otherBranch->getKey(),
            ],
        );
        $workspaceBudget = app(CreateFinancialBudget::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->budgetData($category, $mainBranch),
                'name' => 'بودجه مشترک سازمان',
                'branch_id' => null,
            ],
        );

        $viewer = User::factory()->create();
        $tenant->users()->attach($viewer->getKey(), ['role' => 'member']);

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'branch-budget-manager',
            'name' => 'Branch budget manager',
            'permissions' => json_encode(
                ['finance.view', 'finance.manage'],
                JSON_THROW_ON_ERROR,
            ),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $workspace->users()->attach($viewer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'branch-budget-manager',
            'status' => 'active',
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $mainBranch->getKey(),
            'user_id' => $viewer->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.budgets.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/budgets/index')
                ->where('canManageWorkspaceWide', false)
                ->has('budgets', 1)
                ->where('budgets.0.id', (int) $mainBudget->getKey())
                ->has('branches', 1)
                ->where('branches.0.id', (int) $mainBranch->getKey())
                ->has('currencies', 1)
                ->where('currencies.0', 'USD'));

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.budgets.store', $workspace), [
                ...$this->budgetData($category, $mainBranch),
                'name' => 'بودجه دوره بعدی شعبه خود',
                'starts_on' => now()->addDays(31)->toDateString(),
                'ends_on' => now()->addDays(40)->toDateString(),
            ])
            ->assertRedirect();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.budgets.store', $workspace), [
                ...$this->budgetData($category, $mainBranch),
                'name' => 'بودجه غیرمجاز شعبه دیگر',
                'branch_id' => $otherBranch->getKey(),
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.budgets.store', $workspace), [
                ...$this->budgetData($category, $mainBranch),
                'name' => 'بودجه غیرمجاز مشترک',
                'branch_id' => null,
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.budgets.status', [$workspace, $otherBudget]), [
                'is_active' => false,
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.budgets.status', [$workspace, $workspaceBudget]), [
                'is_active' => false,
            ])
            ->assertForbidden();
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
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: FinancialAccount}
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
                'currency' => 'USD',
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

    private function budgetData(FinancialCategory $category, Branch $branch): array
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
        Branch $branch,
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
