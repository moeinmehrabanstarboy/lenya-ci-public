<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\AuditEvent;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\PersonalSavingGoal;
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

class PersonalFinanceSavingGoalTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_goal_and_progress_tracks_ledger_account_balance_and_reversals(): void
    {
        [$owner, $tenant, $workspace, $account, $incomeCategory, $expenseCategory] = $this->createPersonalFinance();

        $this->actingAs($owner)
            ->get(route('personal-finance.goals.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/goals/index')
                ->where('workspace.id', $workspace->getKey())
                ->has('goals', 0)
                ->has('accounts', 1));

        $this->post(route('personal-finance.goals.store'), [
            'name' => 'صندوق اضطراری',
            'financial_account_id' => $account->getKey(),
            'target_amount' => '500.0000',
            'target_date' => now()->addMonths(6)->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $goal = PersonalSavingGoal::query()->firstOrFail();
        $this->assertSame($tenant->getKey(), $goal->tenant_id);
        $this->assertSame($workspace->getKey(), $goal->workspace_id);
        $this->assertSame($account->getKey(), $goal->financial_account_id);

        $record = app(RecordFinancialTransaction::class);
        $record->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '200.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $incomeCategory->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
            'description' => 'واریز پس‌انداز',
        ]);

        $expense = $record->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '30.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $expenseCategory->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
            'description' => 'برداشت از پس‌انداز',
        ]);

        $this->actingAs($owner)
            ->get(route('personal-finance.goals.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('goals.0.id', $goal->getKey())
                ->where('goals.0.savedAmount', fn ($value): bool => (float) $value === 170.0)
                ->where('goals.0.currency', 'EUR')
                ->where('goals.0.isActive', true));

        app(CurrentTenant::class)->set($tenant);
        app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $expense,
            $owner,
            'اصلاح برداشت',
        );

        $this->actingAs($owner)
            ->get(route('personal-finance.goals.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('goals.0.savedAmount', fn ($value): bool => (float) $value === 200.0));

        $this->patch(route('personal-finance.goals.status', $goal), [
            'is_active' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $this->assertDatabaseHas('personal_saving_goals', [
            'id' => $goal->getKey(),
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'financial.saving_goal.created',
            'subject_id' => $goal->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'financial.saving_goal.status_changed',
            'subject_id' => $goal->getKey(),
        ]);
    }

    public function test_a_savings_account_can_only_be_assigned_to_one_goal(): void
    {
        [$owner, , , $account] = $this->createPersonalFinance();
        $payload = [
            'name' => 'هدف اول',
            'financial_account_id' => $account->getKey(),
            'target_amount' => '100.0000',
        ];

        $this->actingAs($owner)
            ->post(route('personal-finance.goals.store'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->post(route('personal-finance.goals.store'), [
            ...$payload,
            'name' => 'هدف دوم',
        ])->assertSessionHasErrors('financial_account_id');

        $this->assertDatabaseCount('personal_saving_goals', 1);
    }

    public function test_personal_saving_goals_reject_members_without_management_role(): void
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
            ->get(route('personal-finance.goals.index'))
            ->assertForbidden();

        $this->assertDatabaseCount('personal_saving_goals', 0);
    }

    private function createPersonalFinance(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پس‌انداز',
            'type' => 'bank',
            'currency' => 'EUR',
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

        return [$owner, $tenant, $workspace, $account, $incomeCategory, $expenseCategory];
    }
}
