<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\CreatePersonalSavingGoal;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\UserPreferences\UserPreferenceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalFinanceCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_uses_transactions_goals_and_budget_dates_for_the_selected_month(): void
    {
        [$owner, $tenant, $workspace, $account, $income, $expense] = $this->fixture();
        $monthStart = CarbonImmutable::parse('2025-03-21 00:00:00', 'UTC');
        $transactionDate = CarbonImmutable::parse('2025-03-22 12:00:00', 'UTC');
        $goalDate = CarbonImmutable::parse('2025-03-24 00:00:00', 'UTC');
        $budgetStart = CarbonImmutable::parse('2025-03-26 00:00:00', 'UTC');
        $budgetEnd = CarbonImmutable::parse('2025-03-31 00:00:00', 'UTC');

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
            ->get(route('personal-finance.calendar.index', ['month' => '1404-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/calendar/index')
                ->where('workspace.id', $workspace->getKey())
                ->where('month', '1404-01')
                ->has('events', 4)
                ->where('events.0.kind', 'transaction')
                ->where('events.0.date', $transactionDate->toDateString())
                ->where('events.1.kind', 'goal')
                ->where('events.1.date', $goalDate->toDateString())
                ->where('events.2.kind', 'budget')
                ->where('events.2.date', $budgetStart->toDateString())
                ->where('events.3.date', $budgetEnd->toDateString()));
    }

    public function test_calendar_uses_gregorian_month_keys_for_english_locale(): void
    {
        [$owner, $tenant, $workspace, $account, $income, $expense] = $this->fixture();
        $this->travelTo(CarbonImmutable::parse('2025-04-15 12:00:00', 'UTC'));
        app(UserPreferenceService::class)->update($owner, ['locale' => 'en']);

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '40.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $income->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => CarbonImmutable::parse('2025-03-22 12:00:00', 'UTC')->toDateTimeString(),
        ]);

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '12.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $expense->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => CarbonImmutable::parse('2025-04-02 12:00:00', 'UTC')->toDateTimeString(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.calendar.index', ['month' => '2025-03']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/calendar/index')
                ->where('locale', 'en')
                ->where('month', '2025-03')
                ->has('events', 1)
                ->where('events.0.kind', 'transaction')
                ->where('events.0.date', '2025-03-22'));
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
