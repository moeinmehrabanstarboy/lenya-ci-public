<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\CreatePersonalSavingGoal;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalFinanceCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_uses_transactions_goals_and_budget_dates_for_the_selected_month(): void
    {
        [$owner, $tenant, $workspace, $account, $income, $expense] = $this->fixture();
        $monthStart = now()->startOfMonth();
        $transactionDate = $monthStart->copy()->addDays(1);
        $goalDate = $monthStart->copy()->addDays(3);
        $budgetStart = $monthStart->copy()->addDays(5);
        $budgetEnd = $monthStart->copy()->addDays(10);

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '125.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $income->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => $transactionDate->toDateTimeString(),
        ]);

        app(CreatePersonalSavingGoal::class)->execute($workspace, $owner, [
            'name' => 'هدف سفر',
            'financial_account_id' => $account->getKey(),
            'target_amount' => '500.0000',
            'target_date' => $goalDate->toDateString(),
        ]);

        app(CreateFinancialBudget::class)->execute($workspace, $owner, [
            'name' => 'بودجه خوراک',
            'category_id' => $expense->getKey(),
            'target_amount' => '200.0000',
            'currency' => 'EUR',
            'starts_on' => $budgetStart->toDateString(),
            'ends_on' => $budgetEnd->toDateString(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.calendar.index', ['month' => $monthStart->format('Y-m')]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/calendar/index')
                ->where('workspace.id', $workspace->getKey())
                ->where('month', $monthStart->format('Y-m'))
                ->has('events', 4)
                ->where('events.0.kind', 'transaction')
                ->where('events.0.date', $transactionDate->toDateString())
                ->where('events.1.kind', 'goal')
                ->where('events.1.date', $goalDate->toDateString())
                ->where('events.2.kind', 'budget')
                ->where('events.2.date', $budgetStart->toDateString())
                ->where('events.3.date', $budgetEnd->toDateString()));
    }

    public function test_calendar_rejects_non_manager_members(): void
    {
        [$owner, $tenant, $workspace] = $this->fixture();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.calendar.index'))
            ->assertForbidden();
    }

    private function fixture(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب اصلی',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'درآمد');
        $expense = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'expense', 'خوراک');

        return [$owner, $tenant, $workspace, $account, $income, $expense];
    }
}
