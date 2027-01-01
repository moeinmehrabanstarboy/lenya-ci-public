<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\UserPreferences\UserPreferenceService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Calendar\PersianCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalFinanceReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_report_uses_ledger_filters_currencies_and_reversals(): void
    {
        // Keep the original transactions and their reversal in one calendar month.
        // CI may run on the first day of a month, which otherwise splits the report
        // into an extra monthly row and makes this fixture depend on the wall clock.
        $this->travelTo(now()->startOfMonth()->addDays(14)->setTime(12, 0));

        $expectedPeriod = app(PersianCalendar::class)->monthBounds(
            CarbonImmutable::instance(now()),
            (string) config('app.timezone', 'UTC'),
        )['period'];

        [$owner, $tenant, $workspace, $account, $usdAccount, $income, $expense] = $this->fixture();

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income', 'amount' => '100.0000', 'currency' => 'EUR',
            'financial_account_id' => $account->getKey(), 'category_id' => $income->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->subDays(2)->toDateTimeString(),
        ]);
        $reversedExpense = app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'expense', 'amount' => '25.0000', 'currency' => 'EUR',
            'financial_account_id' => $account->getKey(), 'category_id' => $expense->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->subDay()->toDateTimeString(),
        ]);
        app(ReverseFinancialTransaction::class)->execute($workspace, $reversedExpense, $owner, 'اصلاح');
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'expense', 'amount' => '12.5000', 'currency' => 'USD',
            'financial_account_id' => $usdAccount->getKey(), 'category_id' => $expense->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.reports.index', [
                'from' => now()->subDays(3)->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/reports/index')
                ->has('summary', 2)
                ->where('summary.0.currency', 'EUR')
                ->where('summary.0.incomeTotal', fn ($value): bool => (float) $value === 100.0)
                ->where('summary.0.expenseTotal', fn ($value): bool => (float) $value === 0.0)
                ->where('summary.0.netTotal', fn ($value): bool => (float) $value === 100.0)
                ->where('summary.1.currency', 'USD')
                ->where('summary.1.expenseTotal', fn ($value): bool => (float) $value === 12.5)
                ->has('categories', 3)
                ->has('monthly', 2)
                ->where('monthly.0.period', $expectedPeriod)
                ->where('monthly.1.period', $expectedPeriod)
                ->where('monthly.0.currency', 'EUR')
                ->where('monthly.0.incomeTotal', fn ($value): bool => (float) $value === 100.0)
                ->where('monthly.0.expenseTotal', fn ($value): bool => (float) $value === 0.0)
                ->where('monthly.1.currency', 'USD')
                ->where('monthly.1.expenseTotal', fn ($value): bool => (float) $value === 12.5));
    }

    public function test_personal_report_groups_monthly_totals_by_the_active_calendar_for_all_supported_locales(): void
    {
        $timezone = (string) config('app.timezone', 'UTC');
        $this->travelTo(CarbonImmutable::parse('2026-04-15 12:00:00', $timezone));

        [$owner, $tenant, $workspace, $account, , $income, $expense] = $this->fixture();

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '25.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $income->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => CarbonImmutable::parse('2026-03-31 12:00:00', $timezone)->toDateTimeString(),
        ]);

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '10.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $expense->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => CarbonImmutable::parse('2026-04-01 12:00:00', $timezone)->toDateTimeString(),
        ]);

        foreach (['fa', 'en', 'zh', 'fr', 'ru'] as $locale) {
            app(UserPreferenceService::class)->update($owner, ['locale' => $locale]);

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->get(route('personal-finance.reports.index', [
                    'from' => '2026-03-01',
                    'to' => '2026-04-15',
                ]))
                ->assertOk()
                ->assertInertia(function (Assert $page) use ($locale): void {
                    $page
                        ->component('verticals/personal-finance/reports/index')
                        ->where('locale', $locale);

                    if ($locale === 'fa') {
                        $page
                            ->has('monthly', 1)
                            ->where('monthly.0.period', '1405-01')
                            ->where('monthly.0.currency', 'EUR')
                            ->where('monthly.0.incomeTotal', fn ($value): bool => (float) $value === 25.0)
                            ->where('monthly.0.expenseTotal', fn ($value): bool => (float) $value === 10.0);

                        return;
                    }

                    $page
                        ->has('monthly', 2)
                        ->where('monthly.0.period', '2026-03')
                        ->where('monthly.0.currency', 'EUR')
                        ->where('monthly.0.incomeTotal', fn ($value): bool => (float) $value === 25.0)
                        ->where('monthly.1.period', '2026-04')
                        ->where('monthly.1.currency', 'EUR')
                        ->where('monthly.1.expenseTotal', fn ($value): bool => (float) $value === 10.0);
                });
        }
    }

    public function test_personal_report_validates_date_order_and_rejects_non_managers(): void
    {
        [$owner, $tenant, $workspace] = $this->fixture();

        $this->actingAs($owner)
            ->get(route('personal-finance.reports.index', [
                'from' => now()->toDateString(),
                'to' => now()->subDay()->toDateString(),
            ]))
            ->assertSessionHasErrors('to');

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(), 'role' => 'member', 'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.reports.index'))
            ->assertForbidden();
    }

    public function test_personal_report_exports_csv_with_private_no_store_headers(): void
    {
        [$owner, $tenant, $workspace, $account, , , $expense] = $this->fixture();
        app(UserPreferenceService::class)->update($owner, ['locale' => 'en']);
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'expense', 'amount' => '5.0000', 'currency' => 'EUR',
            'financial_account_id' => $account->getKey(), 'category_id' => $expense->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $response = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.reports.export'));

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('cache-control', 'no-store, private');

        $this->assertStringContainsString('Section,Title,Type,Currency,Amount', $response->streamedContent());
        $this->assertStringContainsString('Summary,Expense,expense,EUR,5', $response->streamedContent());
    }

    private function fixture(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یورو', 'type' => 'bank', 'currency' => 'EUR',
        ]);
        $usdAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب دلار', 'type' => 'bank', 'currency' => 'USD',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'حقوق');
        $expense = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'expense', 'خوراک');

        return [$owner, $tenant, $workspace, $account, $usdAccount, $income, $expense];
    }
}
