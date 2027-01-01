<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\UserPreferences\UserPreferenceService;
use Carbon\CarbonImmutable;
use App\Services\Workspaces\CreateBusinessWorkspace;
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

    public function test_personal_finance_dashboard_uses_gregorian_month_start_for_english_locale(): void
    {
        $timezone = (string) config('app.timezone', 'UTC');
        $this->travelTo(CarbonImmutable::parse('2026-03-31 12:00:00', $timezone));

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(UserPreferenceService::class)->update($owner, ['locale' => 'en']);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/index')
                ->where('locale', 'en')
                ->where('period.from', '2026-03-01')
                ->where('period.to', '2026-03-31'));
    }

    public function test_personal_finance_aggregates_income_and_expenses_from_all_owned_businesses_into_one_shared_account(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $personalAccount = app(CreateFinancialAccount::class)->execute(
            $personalWorkspace,
            $owner,
            [
                'name' => 'بانک ملی شخصی',
                'type' => 'bank',
                'currency' => 'USD',
                'institution_name' => 'بانک ملی',
                'reference_hint' => '4821',
            ],
        );

        $businesses = [];
        foreach (['فروشگاه اول', 'فروشگاه دوم'] as $name) {
            $workspace = app(CreateBusinessWorkspace::class)->execute(
                $owner,
                ['name' => $name, 'workspace_profile' => 'commercial.retail'],
                [
                    'name' => $name.' سازمان',
                    'business_type' => 'retail',
                    'currency' => 'USD',
                    'timezone' => 'UTC',
                ],
            );

            $businessAccount = app(CreateFinancialAccount::class)->execute(
                $workspace,
                $owner,
                [
                    'name' => 'بانک ملی',
                    'type' => 'bank',
                    'currency' => 'USD',
                    'shared_account_id' => $personalAccount->getKey(),
                ],
            );

            $this->assertSame(
                (int) $personalAccount->getKey(),
                (int) $businessAccount->shared_account_id,
            );

            $businesses[] = [$workspace, $businessAccount];
        }

        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $businesses[0][0],
            $owner,
            'income',
            'درآمد فروشگاه اول',
        );
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $businesses[1][0],
            $owner,
            'expense',
            'هزینه فروشگاه دوم',
        );

        app(RecordFinancialTransaction::class)->execute($businesses[0][0], $owner, [
            'type' => 'income',
            'amount' => '100.0000',
            'currency' => 'USD',
            'financial_account_id' => $businesses[0][1]->getKey(),
            'category_id' => $incomeCategory->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ]);
        app(RecordFinancialTransaction::class)->execute($businesses[1][0], $owner, [
            'type' => 'expense',
            'amount' => '30.0000',
            'currency' => 'USD',
            'financial_account_id' => $businesses[1][1]->getKey(),
            'category_id' => $expenseCategory->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $this->actingAs($owner)
            ->get(route('personal-finance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/index')
                ->where('summary.0.currency', 'USD')
                ->where('summary.0.incomeTotal', fn ($value): bool => (float) $value === 100.0)
                ->where('summary.0.expenseTotal', fn ($value): bool => (float) $value === 30.0)
                ->where('summary.0.netTotal', fn ($value): bool => (float) $value === 70.0)
                ->has('includedWorkspaces', 3)
                ->has('accounts', 1)
                ->where('accounts.0.id', $personalAccount->getKey())
                ->where('accounts.0.balance', fn ($value): bool => (float) $value === 70.0)
                ->where('accounts.0.isShared', true)
                ->where('accounts.0.sourceWorkspaces', fn ($names): bool => collect($names)->count() === 3
                    && collect($names)->contains('فضای شخصی')
                    && collect($names)->contains($businesses[0][0]->name)
                    && collect($names)->contains($businesses[1][0]->name))
                ->has('recentTransactions', 2)
                ->where('recentTransactions.0.workspaceName', $businesses[1][0]->name)
                ->where('recentTransactions.1.workspaceName', $businesses[0][0]->name)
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
