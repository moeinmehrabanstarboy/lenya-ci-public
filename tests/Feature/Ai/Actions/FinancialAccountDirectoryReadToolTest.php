<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\AiConversation;
use App\Models\FinancialAccount;
use App\Models\Plan;
use App\Models\User;
use App\Models\WorkspaceRole;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class FinancialAccountDirectoryReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_financial_account_balances_are_limited_to_the_readers_assigned_branches(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری محدوده شعب حساب'],
            ['name' => 'سازمان محدوده شعب حساب', 'business_type' => 'retail', 'currency' => 'USD'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز حساب',
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه غیرمجاز حساب',
            'status' => 'active',
        ]);

        $accountA = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب شعبه مجاز',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branchA->getKey(),
        ]);
        app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب شعبه غیرمجاز',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branchB->getKey(),
        ]);
        app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب سراسری مدیر',
            'type' => 'cash',
            'currency' => 'USD',
        ]);

        $category = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'درآمد شعبه');
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '50.0000',
            'currency' => 'USD',
            'branch_id' => $branchA->getKey(),
            'financial_account_id' => $accountA->getKey(),
            'category_id' => $category->getKey(),
            'idempotency_key' => 'branch-finance-account-read-a',
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $accountB = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchB->getKey())
            ->firstOrFail();
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '900.0000',
            'currency' => 'USD',
            'branch_id' => $branchB->getKey(),
            'financial_account_id' => $accountB->getKey(),
            'category_id' => $category->getKey(),
            'idempotency_key' => 'branch-finance-account-read-b',
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'finance-branch-reader',
            'name' => 'مشاهده‌گر مالی شعبه',
            'permissions' => ['finance.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'finance-branch-reader',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchA->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $conversation = AiConversation::query()->create([
            'user_id' => $reader->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Branch financial account directory integration',
        ]);
        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $reader->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $reader,
            'tenant' => $tenant,
            'workspace' => $workspace,
        ];

        $registry = app(ToolRegistry::class);
        $this->assertContains('finance.accounts.read', array_column($registry->availableTo($context), 'key'));
        $result = $registry->preview('finance.accounts.read', [], $context);

        $this->assertSame(1, $result['total']);
        $this->assertCount(1, $result['accounts']);
        $this->assertSame('حساب شعبه مجاز', $result['accounts'][0]['name']);
        $this->assertSame('50.0000', $result['accounts'][0]['balance']);
        $this->assertSame('USD', $result['accounts'][0]['currency']);
        $this->assertStringNotContainsString('حساب شعبه غیرمجاز', json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('حساب سراسری مدیر', json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('900.0000', json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function test_financial_account_directory_is_bounded_and_excludes_bank_reference_fields(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری حساب‌های مالی'],
            [
                'name' => 'سازمان حساب‌های مالی',
                'business_type' => 'retail',
            ],
        );
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);
        app(CurrentWorkspace::class)->set($workspace);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب عملیاتی آزمون',
            'type' => 'bank',
            'currency' => 'USD',
            'institution_name' => 'نام محرمانه بانک',
            'reference_hint' => 'شماره مرجع محرمانه',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'درآمد حساب آزمون');
        $expense = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'expense', 'هزینه حساب آزمون');
        $transactions = app(RecordFinancialTransaction::class);
        $transactions->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '100.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'category_id' => $income->getKey(),
            'idempotency_key' => 'ai-workspace-account-balance-income',
            'occurred_at' => now()->toDateTimeString(),
        ]);
        $transactions->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '20.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'category_id' => $expense->getKey(),
            'idempotency_key' => 'ai-workspace-account-balance-expense',
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Finance account directory integration',
        ]);

        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
        ];

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');
        $this->assertContains('finance.accounts.read', $keys);

        $result = $registry->preview('finance.accounts.read', [], $context);

        $this->assertSame(1, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertCount(1, $result['accounts']);
        $this->assertSame('حساب عملیاتی آزمون', $result['accounts'][0]['name']);
        $this->assertSame('bank', $result['accounts'][0]['type']);
        $this->assertSame('USD', $result['accounts'][0]['currency']);
        $this->assertTrue($result['accounts'][0]['is_active']);
        $this->assertTrue($result['accounts'][0]['has_transactions']);
        $this->assertSame('80.0000', $result['accounts'][0]['balance']);
        $this->assertSame('USD', $result['accounts'][0]['currency']);
        $this->assertArrayHasKey('account_id', $result['accounts'][0]);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $result['accounts'][0]['expected_revision']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['نام محرمانه بانک', 'شماره مرجع محرمانه', 'institution_name', 'reference_hint'] as $sensitiveField) {
            $this->assertStringNotContainsString($sensitiveField, $encoded);
        }
    }
}
