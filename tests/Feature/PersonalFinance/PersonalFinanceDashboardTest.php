<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalFinanceDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_finance_dashboard_uses_the_personal_workspace_ledger(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب شخصی',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه',
        );

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '100.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'category_id' => $incomeCategory->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ]);
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '20.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'category_id' => $expenseCategory->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $this->actingAs($owner)
            ->get(route('personal-finance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/index')
                ->where('workspace.id', $workspace->getKey())
                ->where('summary.0.currency', 'USD')
                ->where('summary.0.incomeTotal', fn ($value): bool => (float) $value === 100.0)
                ->where('summary.0.expenseTotal', fn ($value): bool => (float) $value === 20.0)
                ->where('accounts.0.balance', fn ($value): bool => (float) $value === 80.0)
                ->has('recentTransactions', 2)
                ->where('recentTransactions.0.currency', 'USD')
            );
    }

    public function test_personal_finance_dashboard_rejects_non_manager_members(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.index'))
            ->assertForbidden();
    }
}
