<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
