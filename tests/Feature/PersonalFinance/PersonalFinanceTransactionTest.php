<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\EnsureDefaultFinancialCategories;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalFinanceTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_and_record_income_expense_and_transfers(): void
    {
        [$owner, $workspace, $cash, $bank, $income, $expense] = $this->createPersonalFinance();

        $this->actingAs($owner)
            ->get(route('personal-finance.transactions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/transactions/index')
                ->where('workspace.id', $workspace->getKey())
                ->has('accounts', 2)
                ->has('categories', 24)
                ->where('entries.total', 0));

        $this->post(route('personal-finance.transactions.store'), [
            'type' => 'income',
            'amount' => '120.5000',
            'currency' => 'EUR',
            'financial_account_id' => $cash->getKey(),
            'category_id' => $income->getKey(),
            'occurred_at' => now()->toDateTimeString(),
            'description' => 'حقوق',
            'idempotency_key' => 'personal-income-2026-0001',
        ])->assertRedirect();

        $this->post(route('personal-finance.transactions.store'), [
            'type' => 'expense',
            'amount' => '20.2500',
            'currency' => 'EUR',
            'financial_account_id' => $cash->getKey(),
            'category_id' => $expense->getKey(),
            'occurred_at' => now()->toDateTimeString(),
            'description' => 'خرید روزانه',
            'idempotency_key' => 'personal-expense-2026-001',
        ])->assertRedirect();

        $this->post(route('personal-finance.transactions.store'), [
            'type' => 'transfer',
            'amount' => '15.0000',
            'currency' => 'EUR',
            'financial_account_id' => $cash->getKey(),
            'destination_account_id' => $bank->getKey(),
            'occurred_at' => now()->toDateTimeString(),
            'description' => 'انتقال به پس‌انداز',
            'idempotency_key' => 'personal-transfer-2026-01',
        ])->assertRedirect();

        $this->assertDatabaseCount('ledger_entries', 3);
        $this->assertDatabaseCount('ledger_lines', 6);

        $this->actingAs($owner)
            ->get(route('personal-finance.transactions.index', ['type' => 'income', 'search' => 'حقوق']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('entries.total', 1)
                ->where('entries.data.0.description', 'حقوق')
                ->where('entries.data.0.type', 'income'));
    }

    public function test_owner_can_create_personal_income_and_expense_categories(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $this->withSession(['current_tenant_id' => $tenant->getKey()]);

        $this->actingAs($owner)
            ->post(route('personal-finance.categories.store'), [
                'type' => 'expense',
                'name' => 'خوراک',
                'icon' => 'utensils',
                'color' => '#D97706',
            ])
            ->assertRedirect();

        app(CurrentTenant::class)->set($tenant);

        $this->assertDatabaseHas('financial_categories', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $tenant->personalWorkspace()->value('id'),
            'type' => 'expense',
            'name' => 'خوراک',
            'icon' => 'utensils',
            'color' => '#D97706',
            'is_active' => true,
        ]);

        $this->post(route('personal-finance.categories.store'), [
            'type' => 'expense',
            'name' => 'خوراک',
        ])->assertSessionHasErrors('name');

        $this->get(route('personal-finance.transactions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('categories', fn ($categories) => collect($categories)->contains(
                    fn ($item) => $item['name'] === 'خوراک' && $item['type'] === 'expense',
                )));
    }

    public function test_personal_transaction_can_be_reversed_once_without_mutating_the_original(): void
    {
        [$owner, , $cash, , $income] = $this->createPersonalFinance();
        $tenant = $owner->tenants()->firstOrFail();

        $this->actingAs($owner)->post(route('personal-finance.transactions.store'), [
            'type' => 'income',
            'amount' => '75.0000',
            'currency' => 'EUR',
            'financial_account_id' => $cash->getKey(),
            'category_id' => $income->getKey(),
            'occurred_at' => now()->toDateTimeString(),
            'description' => 'درآمد قابل برگشت',
            'idempotency_key' => 'personal-reversal-2026-001',
        ])->assertRedirect();

        app(CurrentTenant::class)->set($tenant);

        $original = LedgerEntry::query()->firstOrFail();
        $originalAmount = $original->amount;

        $this->post(route('personal-finance.transactions.reverse', $original), [
            'reason' => 'ثبت اشتباه',
        ])->assertRedirect();

        app(CurrentTenant::class)->set($tenant);

        $this->assertDatabaseCount('ledger_entries', 2);
        $this->assertDatabaseCount('ledger_lines', 4);
        $this->assertSame($originalAmount, $original->fresh()->amount);
        $this->assertDatabaseHas('ledger_entries', [
            'reversal_of_id' => $original->getKey(),
            'type' => 'reversal',
        ]);

        $this->post(route('personal-finance.transactions.reverse', $original), [
            'reason' => 'تلاش تکراری',
        ])->assertSessionHasErrors('entry');

        $this->assertDatabaseCount('ledger_entries', 2);
    }

    public function test_personal_transaction_routes_reject_members_without_management_role(): void
    {
        [$owner, $workspace] = $this->createPersonalFinance();

        $tenant = $owner->tenants()->firstOrFail();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.transactions.index'))
            ->assertForbidden();
    }

    public function test_transaction_page_provisions_shared_default_categories_with_visual_metadata(): void
    {
        [$owner, $workspace] = $this->createPersonalFinance();

        $this->actingAs($owner)
            ->get(route('personal-finance.transactions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/transactions/index')
                ->has('categories', 24));

        $this->assertDatabaseHas('financial_categories', [
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'template_key' => 'expense-home',
            'type' => 'expense',
            'name' => 'خانه و مسکن',
            'icon' => 'house',
            'color' => '#0F766E',
            'is_system' => true,
        ]);
    }


    public function test_financial_category_metadata_repair_restores_a_missing_template_key(): void
    {
        Schema::table('financial_categories', function (Blueprint $table): void {
            $table->dropUnique('financial_categories_template_unique');
            $table->dropColumn('template_key');
        });

        $migration = require database_path('migrations/2026_12_12_140000_repair_financial_category_template_key.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('financial_categories', 'template_key'));
        $this->assertTrue(Schema::hasIndex('financial_categories', 'financial_categories_template_unique'));

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        app(EnsureDefaultFinancialCategories::class)->execute($workspace);

        $this->assertDatabaseHas('financial_categories', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'template_key' => 'expense-home',
            'type' => 'expense',
            'name' => 'خانه و مسکن',
        ]);
    }

    private function createPersonalFinance(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $this->withSession(['current_tenant_id' => $tenant->getKey()]);

        $cash = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب جاری',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        $bank = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'پس‌انداز',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'درآمد');
        $expense = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'expense', 'هزینه');

        return [$owner, $workspace, $cash, $bank, $income, $expense];
    }
} 
