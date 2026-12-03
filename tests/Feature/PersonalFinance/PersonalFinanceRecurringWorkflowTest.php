<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalFinanceRecurringWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_recurring_reminder_can_be_previewed_paused_resumed_and_reviewed_without_posting_a_transaction(): void
    {
        Carbon::setTestNow('2026-12-03 12:00:00');
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پرداخت هزینه‌های دوره‌ای',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه‌های تکرارشونده',
        );

        $session = ['current_tenant_id' => $tenant->getKey()];
        $rulePayload = [
            'title' => 'هزینه اشتراک ماهانه',
            'type' => 'expense',
            'amount' => '12.5000',
            'currency' => 'USD',
            'cadence' => 'monthly',
            'start_date' => '2026-12-03',
            'end_date' => '2027-02-03',
            'timezone' => 'Europe/Berlin',
            'financial_account_id' => $account->getKey(),
            'category_id' => $category->getKey(),
            'description' => 'یادآوری برای بررسی پرداخت اشتراک',
            'idempotency_key' => 'personal-recurring-create-0001',
        ];

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('personal-finance.recurring.store'), $rulePayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $rule = DB::table('personal_finance_recurring_rules')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $rulePayload['idempotency_key'])
            ->firstOrFail();

        $this->actingAs($owner)
            ->withSession($session)
            ->put(route('personal-finance.recurring.update', ['rule' => $rule->id]), [
                'expected_revision' => 1,
                'title' => 'هزینه اشتراک ماهانه به‌روزشده',
                'type' => 'expense',
                'amount' => '13.5000',
                'currency' => 'USD',
                'cadence' => 'monthly',
                'start_date' => '2026-12-03',
                'end_date' => '2027-02-03',
                'timezone' => 'Europe/Berlin',
                'financial_account_id' => $account->getKey(),
                'category_id' => $category->getKey(),
                'description' => 'مبلغ جدید برای بررسی دستی',
                'idempotency_key' => 'personal-recurring-update-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('personal_finance_recurring_rules', [
            'id' => $rule->id,
            'title' => 'هزینه اشتراک ماهانه به‌روزشده',
            'amount' => '13.5000',
            'revision' => 2,
        ]);

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('personal-finance.recurring.preview', ['rule' => $rule->id]))
            ->assertOk()
            ->assertJsonPath('mode', 'reminder_only')
            ->assertJsonPath('ledgerEntryCreated', false)
            ->assertJsonPath('automaticPaymentEnabled', false)
            ->assertJsonPath('nextOccurrence', '2026-12-03')
            ->assertJsonPath('followingOccurrence', '2027-01-03');

        $this->actingAs($owner)
            ->withSession($session)
            ->patch(route('personal-finance.recurring.status', ['rule' => $rule->id]), [
                'expected_revision' => 2,
                'action' => 'pause',
                'reason' => 'توقف موقت برای بازبینی بودجه',
                'idempotency_key' => 'personal-recurring-pause-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('personal_finance_recurring_rules', [
            'id' => $rule->id,
            'status' => 'paused',
            'revision' => 3,
        ]);

        $this->actingAs($owner)
            ->withSession($session)
            ->patch(route('personal-finance.recurring.status', ['rule' => $rule->id]), [
                'expected_revision' => 3,
                'action' => 'resume',
                'idempotency_key' => 'personal-recurring-resume-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->withSession($session)
            ->post(route('personal-finance.recurring.occurrences.store', ['rule' => $rule->id]), [
                'due_date' => '2026-12-03',
                'action' => 'reviewed',
                'note' => 'موعد بررسی شد؛ پرداخت باید دستی انجام شود.',
                'idempotency_key' => 'personal-recurring-review-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('personal_finance_recurring_rules', [
            'id' => $rule->id,
            'status' => 'active',
            'revision' => 5,
            'next_due_date' => '2027-01-03',
        ]);
        $this->assertDatabaseHas('personal_finance_recurring_occurrences', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $rule->id,
            'due_date' => '2026-12-03',
            'status' => 'reviewed',
            'note' => 'موعد بررسی شد؛ پرداخت باید دستی انجام شود.',
        ]);

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('personal-finance.recurring.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/recurring/index')
                ->where('automaticPostingEnabled', false)
                ->where('workspace.id', $workspace->getKey())
                ->has('rules', 1)
                ->has('occurrences', 1)
            );

        $this->assertSame(
            0,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
    }
}
