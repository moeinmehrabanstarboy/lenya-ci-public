<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProjectPeriodReportReadToolTest extends TestCase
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

    public function test_period_report_uses_real_project_accounting_data_and_preserves_branch_and_project_currency_scope(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);

        $firstBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه پروژه اول',
            'code' => 'AI-PERIOD-ONE',
        ]);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه پروژه دوم',
            'code' => 'AI-PERIOD-TWO',
        ]);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $this->assertMatchesRegularExpression('/^[A-Z]{3}$/', $currency);

        $firstAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پروژه شعبه اول',
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $firstBranch->getKey(),
        ]);
        $secondAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پروژه شعبه دوم',
            'type' => 'bank',
            'currency' => $currency,
            'branch_id' => $secondBranch->getKey(),
        ]);
        $incomeCategory = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'درآمد پروژه');
        $expenseCategory = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'expense', 'هزینه پروژه');

        $firstProjectId = $this->createProject($workspace, $owner, $firstBranch->getKey(), 'AI-PERIOD-FIRST', 'پروژه اول', $currency);
        $secondProjectId = $this->createProject($workspace, $owner, $secondBranch->getKey(), 'AI-PERIOD-SECOND', 'پروژه دوم', $currency);

        $this->recordProjectAmount($workspace, $owner, $firstProjectId, $firstAccount, $incomeCategory, 'income', '100.0000', 'ai-project-period-first-income');
        $this->recordProjectAmount($workspace, $owner, $firstProjectId, $firstAccount, $expenseCategory, 'expense', '25.0000', 'ai-project-period-first-expense');
        $this->recordProjectAmount($workspace, $owner, $secondProjectId, $secondAccount, $incomeCategory, 'income', '200.0000', 'ai-project-period-second-income');

        $reader = User::factory()->create();
        $roleKey = 'project-period-reader-'.$reader->getKey();

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'Project period finance reader',
            'permissions' => json_encode(['projects.view', 'finance.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $firstBranch->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'viewer',
            'status' => 'active',
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $from = now()->subDays(2)->toDateString();
        $to = now()->addDays(2)->toDateString();
        $arguments = ['starts_on' => $from, 'ends_on' => $to];
        $ledgerCountBeforeReads = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $readerContext = $ownerContext;
        $readerContext['user'] = $reader;
        $readerResult = app(ToolRegistry::class)->preview(
            'projects.period.report.read',
            $arguments,
            $readerContext,
        );

        $this->assertSame(1, $readerResult['total']);
        $this->assertFalse($readerResult['truncated']);
        $this->assertSame('AI-PERIOD-FIRST', $readerResult['projects'][0]['code']);
        $this->assertSame($currency, $readerResult['projects'][0]['currency']);
        $this->assertSame('100.0000', $readerResult['projects'][0]['income']);
        $this->assertSame('25.0000', $readerResult['projects'][0]['expenses']);
        $this->assertSame('75.0000', $readerResult['projects'][0]['profit']);

        $ownerResult = app(ToolRegistry::class)->preview(
            'projects.period.report.read',
            $arguments,
            $ownerContext,
        );

        $this->assertSame(2, $ownerResult['total']);
        $this->assertSame([$currency, $currency], array_column($ownerResult['projects'], 'currency'));
        $this->assertSame($ledgerCountBeforeReads, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_user_without_finance_view_cannot_read_project_period_report(): void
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
        app(ToolRegistry::class)->preview('projects.period.report.read', [
            'starts_on' => now()->subDays(1)->toDateString(),
            'ends_on' => now()->toDateString(),
        ], [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'project-period-finance-denied',
        ]);
    }

    public function test_period_report_rejects_reversed_and_overlong_date_ranges(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $tool = app(ToolRegistry::class);

        try {
            $tool->preview('projects.period.report.read', [
                'starts_on' => '2026-12-10',
                'ends_on' => '2026-12-01',
            ], $context);
            $this->fail('A reversed project reporting period must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        try {
            $tool->preview('projects.period.report.read', [
                'starts_on' => '2025-01-01',
                'ends_on' => '2026-12-31',
            ], $context);
            $this->fail('A project reporting period longer than 366 days must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    private function createProject(
        Workspace $workspace,
        User $owner,
        int $branchId,
        string $code,
        string $title,
        string $currency,
    ): int {
        return app(ProjectAccountingService::class)->createProject(
            (int) $workspace->getKey(),
            $owner,
            [
                'code' => $code,
                'title' => $title,
                'branch_id' => $branchId,
                'budget_amount' => '0.0000',
                'currency' => $currency,
                'idempotency_key' => 'ai-project-period-create-'.strtolower($code),
            ],
        );
    }

    private function recordProjectAmount(
        Workspace $workspace,
        User $owner,
        int $projectId,
        FinancialAccount $account,
        FinancialCategory $category,
        string $type,
        string $amount,
        string $idempotencyKey,
    ): void {
        app(ProjectAccountingService::class)->recordProjectTransaction(
            (int) $workspace->getKey(),
            $projectId,
            $owner,
            [
                'type' => $type,
                'amount' => $amount,
                'currency' => $account->currency,
                'financial_account_id' => (int) $account->getKey(),
                'category_id' => (int) $category->getKey(),
                'description' => 'Project period report test',
                'occurred_at' => now()->toDateTimeString(),
                'idempotency_key' => $idempotencyKey,
            ],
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
            ['name' => 'فضای گزارش دوره‌ای پروژه'],
            [
                'name' => 'سازمان گزارش دوره‌ای پروژه',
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
                'request_id' => 'project-period-owner-request',
            ],
        ];
    }
}
