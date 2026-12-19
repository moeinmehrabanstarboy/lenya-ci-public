<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\PersonalFinancePageReadToolProvider;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\EnsureDefaultFinancialCategories;
use App\Services\Financial\CreatePersonalSavingGoal;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PersonalFinancePageReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_calendar_read_is_private_owner_scoped_bounded_and_read_only(): void
    {
        $owner = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($owner);

        app(CurrentTenant::class)->set(null);
        $provider = app(PersonalFinancePageReadToolProvider::class);
        $context = [
            'user' => $owner,
            'conversation_scope' => 'private',
        ];

        $definitions = $provider->definitions($context);
        $calendar = collect($definitions)->firstWhere('key', 'personal.finance.calendar.read');

        $this->assertNotNull($calendar);
        $this->assertSame('read', $calendar['operation']);
        $this->assertFalse($calendar['requires_approval']);

        $result = $provider->preview('personal.finance.calendar.read', [], $context);

        $this->assertSame('personal_finance', $result['module']);
        $this->assertSame('calendar', $result['resource']);
        $this->assertMatchesRegularExpression('/^\d{4}-(0[1-9]|1[0-2])$/', $result['month']);
        $this->assertSame([], $result['events']);
        $this->assertTrue($result['read_only']);
        $this->assertLessThanOrEqual(300, count($result['events']));
        $this->assertNull(app(CurrentTenant::class)->id());
    }

    public function test_private_owner_account_read_returns_posted_balances_per_currency_without_bank_reference_fields(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        app(CurrentTenant::class)->set($tenant);

        $usd = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب دلاری شخصی',
            'type' => 'bank',
            'currency' => 'USD',
            'institution_name' => 'بانک محرمانه آزمایشی',
            'reference_hint' => 'PRIVATE-REFERENCE-USD',
        ]);
        $eur = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یورویی شخصی',
            'type' => 'cash',
            'currency' => 'EUR',
        ]);
        app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب خالی شخصی',
            'type' => 'wallet',
            'currency' => 'USD',
        ]);

        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'درآمد شخصی');
        $expense = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'expense', 'هزینه شخصی');
        $transactions = app(RecordFinancialTransaction::class);

        $transactions->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '100.0000',
            'currency' => 'USD',
            'financial_account_id' => $usd->getKey(),
            'category_id' => $income->getKey(),
            'idempotency_key' => 'personal-ai-balance-usd-income',
            'occurred_at' => now()->toDateTimeString(),
        ]);
        $transactions->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '20.0000',
            'currency' => 'USD',
            'financial_account_id' => $usd->getKey(),
            'category_id' => $expense->getKey(),
            'idempotency_key' => 'personal-ai-balance-usd-expense',
            'occurred_at' => now()->toDateTimeString(),
        ]);
        $transactions->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '75.5000',
            'currency' => 'EUR',
            'financial_account_id' => $eur->getKey(),
            'category_id' => $income->getKey(),
            'idempotency_key' => 'personal-ai-balance-eur-income',
            'occurred_at' => now()->toDateTimeString(),
        ]);

        app(CurrentTenant::class)->set(null);
        $provider = app(PersonalFinancePageReadToolProvider::class);
        $context = [
            'user' => $owner,
            'conversation_scope' => 'private',
        ];

        $definition = collect($provider->definitions($context))
            ->firstWhere('key', 'personal.finance.accounts.read');
        $this->assertNotNull($definition);
        $this->assertStringContainsString('posted ledger balance and an opaque expected_revision concurrency token per account', $definition['description']);

        $result = $provider->preview('personal.finance.accounts.read', [], $context);
        $this->assertSame('personal_finance', $result['module']);
        $this->assertSame('accounts', $result['resource']);
        $this->assertCount(3, $result['items']);

        $usdResult = collect($result['items'])->firstWhere('name', 'حساب دلاری شخصی');
        $eurResult = collect($result['items'])->firstWhere('name', 'حساب یورویی شخصی');
        $emptyResult = collect($result['items'])->firstWhere('name', 'حساب خالی شخصی');

        $this->assertNotNull($usdResult);
        $this->assertNotNull($eurResult);
        $this->assertNotNull($emptyResult);
        $this->assertSame('USD', $usdResult['currency']);
        $this->assertSame('80.0000', $usdResult['balance']);
        $this->assertTrue($usdResult['has_transactions']);
        $this->assertSame($usd->revisionFingerprint(), $usdResult['expected_revision']);
        $this->assertArrayNotHasKey('institution_name', $usdResult);
        $this->assertArrayNotHasKey('reference_hint', $usdResult);
        $this->assertSame('EUR', $eurResult['currency']);
        $this->assertSame('75.5000', $eurResult['balance']);
        $this->assertTrue($eurResult['has_transactions']);
        $this->assertSame('USD', $emptyResult['currency']);
        $this->assertSame('0.0000', $emptyResult['balance']);
        $this->assertFalse($emptyResult['has_transactions']);

        foreach (['institution_name', 'reference_hint', 'PRIVATE-REFERENCE-USD', 'بانک محرمانه آزمایشی'] as $privateField) {
            $this->assertStringNotContainsString(
                $privateField,
                json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            );
        }
        $transactions = $provider->preview('personal.finance.transactions.read', [], $context);
        $this->assertCount(3, $transactions['items']);
        $this->assertSame('حساب یورویی شخصی', $transactions['items'][0]['account_name']);
        $this->assertSame('EUR', $transactions['items'][0]['currency']);
        $this->assertStringNotContainsString(
            'financial_account_id',
            json_encode($transactions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
        $this->assertStringNotContainsString(
            'PRIVATE-REFERENCE-USD',
            json_encode($transactions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
        $this->assertNull(app(CurrentTenant::class)->id());
    }

    public function test_budget_and_goal_reads_return_safe_selectors_for_private_owner_only(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        app(CurrentTenant::class)->set($tenant);
        app(EnsureDefaultFinancialCategories::class)->execute($workspace);

        $assigned = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب متصل به هدف',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $available = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب آزاد',
            'type' => 'cash',
            'currency' => 'EUR',
        ]);
        app(CreatePersonalSavingGoal::class)->execute($workspace, $owner, [
            'name' => 'هدف موجود',
            'financial_account_id' => $assigned->getKey(),
            'target_amount' => '900.0000',
        ]);

        app(CurrentTenant::class)->set(null);
        $provider = app(PersonalFinancePageReadToolProvider::class);
        $context = [
            'user' => $owner,
            'conversation_scope' => 'private',
        ];

        $budgetRead = $provider->preview('personal.finance.budgets.read', [], $context);
        $this->assertSame('budgets', $budgetRead['resource']);
        $this->assertNotEmpty($budgetRead['available_categories']);
        $this->assertContains('USD', $budgetRead['currencies']);
        $this->assertContains(
            (int) $budgetRead['available_categories'][0]['selector_id'],
            array_column($budgetRead['available_categories'], 'selector_id'),
        );

        $goalRead = $provider->preview('personal.finance.goals.read', [], $context);
        $this->assertSame('saving_goals', $goalRead['resource']);
        $this->assertNotEmpty($goalRead['available_accounts']);
        $availableIds = array_column($goalRead['available_accounts'], 'selector_id');
        $this->assertContains((int) $available->getKey(), $availableIds);
        $this->assertNotContains((int) $assigned->getKey(), $availableIds);

        $encoded = json_encode([
            'budgets' => $budgetRead,
            'goals' => $goalRead,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'tenant_id',
            'workspace_id',
            'financial_account_id',
            'institution_name',
            'reference_hint',
            'created_by',
        ] as $forbiddenField) {
            $this->assertStringNotContainsString($forbiddenField, $encoded);
        }

        $this->assertNull(app(CurrentTenant::class)->id());
        $this->assertNull(app(CurrentWorkspace::class)->id());
    }

    public function test_calendar_read_is_not_offered_in_workspace_or_foreign_owner_context(): void
    {
        $owner = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($owner);
        $provider = app(PersonalFinancePageReadToolProvider::class);

        $this->assertSame([], $provider->definitions([
            'user' => $owner,
            'conversation_scope' => 'workspace',
        ]));

        $outsider = User::factory()->create();
        $this->assertSame([], $provider->definitions([
            'user' => $outsider,
            'conversation_scope' => 'private',
        ]));
    }
}
