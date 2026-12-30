<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinancialAnalyticsReadToolTest extends TestCase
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

    public function test_financial_analytics_read_tool_uses_real_ledger_data_without_mutating_financial_records(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه تحلیل مالی',
            'code' => 'AI-FIN-ANALYTICS',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی تحلیل',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);
        $incomeCategory = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'درآمد تحلیل');
        $expenseCategory = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'expense', 'هزینه تحلیل');

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            ...$this->transactionData('income', $account, $incomeCategory, $branch),
            'amount' => '100.0000',
            'idempotency_key' => 'ai-fin-analytics-income-001',
        ]);
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            ...$this->transactionData('expense', $account, $expenseCategory, $branch),
            'amount' => '40.0000',
            'idempotency_key' => 'ai-fin-analytics-expense-001',
        ]);

        $euroAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب ارزی تحلیل',
            'type' => 'bank',
            'currency' => 'EUR',
            'branch_id' => $branch->getKey(),
        ]);
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            ...$this->transactionData('income', $euroAccount, $incomeCategory, $branch),
            'amount' => '50.0000',
            'idempotency_key' => 'ai-fin-analytics-euro-001',
        ]);

        $before = [
            'ledger_entries' => DB::table('ledger_entries')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
            'ledger_lines' => DB::table('ledger_lines')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
            'audit_events' => DB::table('audit_events')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
            'chart_accounts' => DB::table('financial_chart_accounts')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
        ];

        $result = app(ToolRegistry::class)->preview('finance.analytics.read', [
            'from' => now()->subDays(30)->toDateString(),
            'to' => now()->toDateString(),
        ], $context);

        $income = collect($result['profit_loss_by_currency'])->firstWhere('currency', 'USD');
        $bank = collect($result['bank_balances_by_currency'])->firstWhere('currency', 'USD');

        $this->assertNotNull($income);
        $this->assertSame('100.0000', $income['income']);
        $this->assertSame('40.0000', $income['expense']);
        $this->assertSame('60.0000', $income['net']);
        $euroIncome = collect($result['profit_loss_by_currency'])->firstWhere('currency', 'EUR');
        $this->assertNotNull($euroIncome);
        $this->assertSame('50.0000', $euroIncome['income']);
        $this->assertSame('0.0000', $euroIncome['expense']);
        $this->assertSame('50.0000', $euroIncome['net']);
        $euroBank = collect($result['bank_balances_by_currency'])->firstWhere('currency', 'EUR');
        $this->assertSame('50.0000', $euroBank['balance_total']);
        $this->assertNotNull($bank);
        $this->assertSame('60.0000', $bank['balance_total']);
        $this->assertSame('disabled', $result['methodology']['cross_currency_conversion']);
        $this->assertTrue($result['methodology']['recorded_data_only']);
        $this->assertSame('scheduled_open_documents_and_cheques', $result['methodology']['forecast_basis']);

        $after = [
            'ledger_entries' => DB::table('ledger_entries')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
            'ledger_lines' => DB::table('ledger_lines')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
            'audit_events' => DB::table('audit_events')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
            'chart_accounts' => DB::table('financial_chart_accounts')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
        ];

        $this->assertSame($before, $after);
        $this->assertDatabaseCount('financial_payables', 0);
        $this->assertDatabaseCount('financial_receivables', 0);
    }

    public function test_user_without_finance_and_report_permissions_cannot_read_financial_analytics(): void
    {
        [, $tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('finance.analytics.read', [], [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'finance-analytics-denied',
        ]);
    }

    private function transactionData(
        string $type,
        FinancialAccount $account,
        FinancialCategory $category,
        Branch $branch,
    ): array {
        return [
            'type' => $type,
            'amount' => '25.0000',
            'currency' => $account->currency,
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'AI financial analytics fixture',
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ];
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
                'currency' => 'USD',
            ],
        );
        app(CurrentTenant::class)->set($tenant);
        app(ManageWorkspaceExchangeRates::class)->record(
            $workspace,
            $owner,
            [
                'quote_currency' => 'EUR',
                'rate' => '1.0800',
                'effective_on' => '2020-01-01',
                'source' => 'manual',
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
