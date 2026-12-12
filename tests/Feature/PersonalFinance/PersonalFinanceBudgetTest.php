<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\AuditEvent;
use App\Models\FinancialBudget;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalFinanceBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_personal_budget_and_track_expenses_and_reversals(): void
    {
        [$owner, $tenant, $workspace, $account, $usdAccount, $category] = $this->createPersonalFinance();

        $this->actingAs($owner)
            ->get(route('personal-finance.budgets.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/budgets/index')
                ->where('workspace.id', $workspace->getKey())
                ->where('categories', fn ($categories) => collect($categories)->contains(
                    fn ($item) => (int) $item['id'] === (int) $category->getKey(),
                ))
                ->has('budgets', 0));

        $startsOn = now()->subDay()->toDateString();
        $endsOn = now()->addDays(30)->toDateString();

        $this->post(route('personal-finance.budgets.store'), [
            'name' => 'بودجه خوراک',
            'category_id' => $category->getKey(),
            'target_amount' => '100.0000',
            'currency' => 'EUR',
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ])->assertRedirect()->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $budget = FinancialBudget::query()
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $this->assertSame($tenant->getKey(), $budget->tenant_id);
        $this->assertSame($workspace->getKey(), $budget->workspace_id);
        $this->assertNull($budget->branch_id);

        $record = app(RecordFinancialTransaction::class);
        $firstExpense = $record->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '75.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $category->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
            'description' => 'خرید خوراک',
        ]);
        $secondExpense = $record->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '10.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $category->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
            'description' => 'خرید اصلاح‌شده',
        ]);

        app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $secondExpense,
            $owner,
            'اصلاح ثبت هزینه',
        );

        $record->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '60.0000',
            'currency' => 'USD',
            'financial_account_id' => $usdAccount->getKey(),
            'category_id' => $category->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
            'description' => 'تراکنش با ارز دیگر',
        ]);

        $this->actingAs($owner)
            ->get(route('personal-finance.budgets.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('budgets.0.id', $budget->getKey())
                ->where('budgets.0.actualAmount', fn ($value): bool => (float) $value === 75.0)
                ->where('budgets.0.targetAmount', '100.0000')
                ->where('budgets.0.currency', 'EUR')
                ->where('budgets.0.isActive', true));

        $this->patch(route('personal-finance.budgets.status', $budget), [
            'is_active' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $this->assertDatabaseHas('financial_budgets', [
            'id' => $budget->getKey(),
            'is_active' => false,
        ]);

        $this->assertSame(
            1,
            AuditEvent::query()
                ->where('event_key', 'financial.budget.created')
                ->where('subject_id', $budget->getKey())
                ->count(),
        );
        $this->assertSame(
            1,
            AuditEvent::query()
                ->where('event_key', 'financial.budget.status_changed')
                ->where('subject_id', $budget->getKey())
                ->count(),
        );

        $this->actingAs($owner)
            ->get(route('personal-finance.budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('budgets.0.actualAmount', fn ($value): bool => (float) $value === 75.0)
                ->where('budgets.0.isActive', false));

        $this->assertDatabaseHas('ledger_entries', [
            'id' => $firstExpense->getKey(),
            'type' => 'expense',
        ]);
        $this->assertDatabaseCount('ledger_entries', 4);
    }

    public function test_personal_budget_rejects_duplicate_active_periods(): void
    {
        [$owner, , $workspace, , , $category] = $this->createPersonalFinance();
        $payload = [
            'name' => 'بودجه اول',
            'category_id' => $category->getKey(),
            'target_amount' => '200.0000',
            'currency' => 'EUR',
            'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
        ];

        $this->actingAs($owner)
            ->post(route('personal-finance.budgets.store'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->post(route('personal-finance.budgets.store'), [
            ...$payload,
            'name' => 'بودجه تکراری',
        ])->assertSessionHasErrors('starts_on');

        $this->assertDatabaseCount('financial_budgets', 1);
    }

    public function test_personal_budget_page_rejects_members_without_management_role(): void
    {
        [$owner, $tenant, $workspace] = $this->createPersonalFinance();

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.budgets.index'))
            ->assertForbidden();

        $this->assertDatabaseCount('financial_budgets', 0);
    }

    private function createPersonalFinance(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یورو',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        $usdAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب دلار',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'خوراک',
        );

        return [$owner, $tenant, $workspace, $account, $usdAccount, $category];
    }
}
