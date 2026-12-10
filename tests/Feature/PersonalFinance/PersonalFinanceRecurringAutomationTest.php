<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PersonalFinanceRecurringAutomationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب ثبت خودکار',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه‌های ماهانه',
        );

        return [$owner, $tenant, $workspace, $account, $category];
    }

    private function createRule(
        User $owner,
        int $tenantId,
        int $accountId,
        int $categoryId,
        string $startDate = '2026-12-01',
        string $dueTime = '11:30',
    ): int
    {
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenantId])
            ->post(route('personal-finance.recurring.store'), [
                'title' => 'اجاره ماهانه',
                'type' => 'expense',
                'amount' => '25.0000',
                'currency' => 'USD',
                'cadence' => 'monthly',
                'start_date' => $startDate,
                'end_date' => null,
                'due_time' => $dueTime,
                'timezone' => 'Europe/Berlin',
                'financial_account_id' => $accountId,
                'category_id' => $categoryId,
                'description' => 'اجاره دفتر',
                'idempotency_key' => 'auto-recurring-create-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return (int) DB::table('personal_finance_recurring_rules')
            ->where('tenant_id', $tenantId)
            ->where('idempotency_key', 'auto-recurring-create-0001')
            ->value('id');
    }

    private function enable(User $owner, int $tenantId, int $ruleId): void
    {
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenantId])
            ->patch(route('personal-finance.recurring.automatic-posting', ['rule' => $ruleId]), [
                'enabled' => true,
                'consent' => true,
                'idempotency_key' => 'auto-recurring-consent-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_automatic_posting_requires_environment_flag_and_explicit_per_rule_consent(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        config(['personal-finance.automatic_posting_enabled' => false]);
        [$owner, $tenant, $workspace, $account, $category] = $this->fixture();
        $ruleId = $this->createRule($owner, (int) $tenant->getKey(), (int) $account->getKey(), (int) $category->getKey());

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('personal-finance.recurring.automatic-posting', ['rule' => $ruleId]), [
                'enabled' => true,
                'consent' => true,
                'idempotency_key' => 'auto-recurring-consent-0002',
            ])
            ->assertSessionHasErrors('automatic_posting');

        $this->assertDatabaseHas('personal_finance_recurring_rules', [
            'id' => $ruleId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'automatic_posting_enabled' => false,
        ]);

        Artisan::call('personal-finance:process-recurring');

        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_consented_due_occurrence_posts_one_ledger_entry_and_is_safe_to_replay(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        config(['personal-finance.automatic_posting_enabled' => true]);
        [$owner, $tenant, $workspace, $account, $category] = $this->fixture();
        $ruleId = $this->createRule($owner, (int) $tenant->getKey(), (int) $account->getKey(), (int) $category->getKey());

        // The global switch alone must never authorize a user's financial rule.
        Artisan::call('personal-finance:process-recurring');
        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $this->enable($owner, (int) $tenant->getKey(), $ruleId);
        Artisan::call('personal-finance:process-recurring');

        $entry = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('amount', '25.0000')
            ->first();

        $this->assertNotNull($entry);
        $this->assertDatabaseHas('personal_finance_recurring_occurrences', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $ruleId,
            'due_date' => '2026-12-01',
            'status' => 'posted',
            'posting_status' => 'posted',
            'ledger_entry_id' => $entry->id,
        ]);

        $this->assertDatabaseHas('personal_finance_recurring_rules', [
            'id' => $ruleId,
            'automatic_posting_enabled' => true,
            'next_due_date' => '2027-01-01',
        ]);

        Artisan::call('personal-finance:process-recurring');

        $this->assertSame(1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('amount', '25.0000')
            ->count());
        $this->assertSame(1, DB::table('personal_finance_recurring_occurrences')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('rule_id', $ruleId)
            ->where('posting_status', 'posted')
            ->count());
    }

    public function test_scheduler_waits_until_the_exact_rule_local_due_time_and_posts_at_that_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:29:00', 'Europe/Berlin'));
        config(['personal-finance.automatic_posting_enabled' => true]);
        [$owner, $tenant, $workspace, $account, $category] = $this->fixture();
        $ruleId = $this->createRule(
            $owner,
            (int) $tenant->getKey(),
            (int) $account->getKey(),
            (int) $category->getKey(),
            '2026-12-10',
            '10:30',
        );
        $this->enable($owner, (int) $tenant->getKey(), $ruleId);

        Artisan::call('personal-finance:process-recurring');
        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        Carbon::setTestNow(Carbon::parse('2026-12-10 10:30:00', 'Europe/Berlin'));
        Artisan::call('personal-finance:process-recurring');

        $entry = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('amount', '25.0000')
            ->first();

        $this->assertNotNull($entry);
        $this->assertSame(
            '10:30:00',
            Carbon::parse((string) $entry->occurred_at, 'UTC')
                ->setTimezone('Europe/Berlin')
                ->format('H:i:s'),
        );
        $this->assertDatabaseHas('personal_finance_recurring_occurrences', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $ruleId,
            'due_date' => '2026-12-10',
            'due_time' => '10:30:00',
            'posting_status' => 'posted',
            'ledger_entry_id' => $entry->id,
        ]);
        $this->assertDatabaseHas('personal_finance_recurring_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $ruleId,
            'event_key' => 'automatic_posting_succeeded',
            'due_date' => '2026-12-10',
            'due_time' => '10:30:00',
        ]);
    }

    public function test_nonexistent_dst_local_due_time_is_blocked_without_ledger_posting(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-28 03:31:00', 'Europe/Berlin'));
        config(['personal-finance.automatic_posting_enabled' => true]);
        [$owner, $tenant, $workspace, $account, $category] = $this->fixture();
        $ruleId = $this->createRule(
            $owner,
            (int) $tenant->getKey(),
            (int) $account->getKey(),
            (int) $category->getKey(),
            '2027-03-28',
            '02:30',
        );
        $this->enable($owner, (int) $tenant->getKey(), $ruleId);

        Artisan::call('personal-finance:process-recurring');

        $this->assertDatabaseHas('personal_finance_recurring_occurrences', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $ruleId,
            'due_date' => '2027-03-28',
            'due_time' => '02:30:00',
            'status' => 'pending',
            'posting_status' => 'needs_review',
            'ledger_entry_id' => null,
        ]);
        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_repeated_dst_local_due_time_is_blocked_without_ledger_posting(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-10-31 03:31:00', 'Europe/Berlin'));
        config(['personal-finance.automatic_posting_enabled' => true]);
        [$owner, $tenant, $workspace, $account, $category] = $this->fixture();
        $ruleId = $this->createRule(
            $owner,
            (int) $tenant->getKey(),
            (int) $account->getKey(),
            (int) $category->getKey(),
            '2027-10-31',
            '02:30',
        );
        $this->enable($owner, (int) $tenant->getKey(), $ruleId);

        Artisan::call('personal-finance:process-recurring');

        $this->assertDatabaseHas('personal_finance_recurring_occurrences', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $ruleId,
            'due_date' => '2027-10-31',
            'due_time' => '02:30:00',
            'status' => 'pending',
            'posting_status' => 'needs_review',
            'ledger_entry_id' => null,
        ]);
        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_automatic_posting_failure_is_audited_and_does_not_advance_the_due_date(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        config(['personal-finance.automatic_posting_enabled' => true]);
        [$owner, $tenant, $workspace, $account, $category] = $this->fixture();
        $ruleId = $this->createRule($owner, (int) $tenant->getKey(), (int) $account->getKey(), (int) $category->getKey());
        $this->enable($owner, (int) $tenant->getKey(), $ruleId);

        DB::table('financial_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $category->getKey())
            ->update(['is_active' => false]);

        Artisan::call('personal-finance:process-recurring');

        $this->assertDatabaseHas('personal_finance_recurring_occurrences', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $ruleId,
            'due_date' => '2026-12-01',
            'posting_status' => 'retry_scheduled',
            'posting_attempts' => 1,
            'ledger_entry_id' => null,
        ]);

        $this->assertDatabaseHas('personal_finance_recurring_rules', [
            'id' => $ruleId,
            'next_due_date' => '2026-12-01',
            'automatic_posting_enabled' => true,
        ]);
        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }
    public function test_nonexistent_dst_local_time_is_held_for_review_and_can_be_skipped_without_posting(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-28 04:00:00', 'Europe/Berlin'));
        config(['personal-finance.automatic_posting_enabled' => true]);
        [$owner, $tenant, $workspace, $account, $category] = $this->fixture();

        $ruleId = $this->createRule(
            $owner,
            (int) $tenant->getKey(),
            (int) $account->getKey(),
            (int) $category->getKey(),
            '2027-03-28',
            '02:30',
        );
        $this->enable($owner, (int) $tenant->getKey(), $ruleId);

        Artisan::call('personal-finance:process-recurring');

        $this->assertDatabaseHas('personal_finance_recurring_occurrences', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $ruleId,
            'due_date' => '2027-03-28',
            'due_time' => '02:30:00',
            'posting_status' => 'needs_review',
            'ledger_entry_id' => null,
        ]);

        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('personal-finance.recurring.automatic-posting', ['rule' => $ruleId]), [
                'enabled' => false,
                'consent' => true,
                'idempotency_key' => 'auto-recurring-dst-disable-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('personal-finance.recurring.automatic-posting', ['rule' => $ruleId]), [
                'enabled' => true,
                'consent' => true,
                'idempotency_key' => 'auto-recurring-dst-enable-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('personal_finance_recurring_occurrences', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $ruleId,
            'due_date' => '2027-03-28',
            'posting_status' => 'needs_review',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('personal-finance.recurring.occurrences.store', ['rule' => $ruleId]), [
                'due_date' => '2027-03-28',
                'action' => 'reviewed',
                'note' => 'این ساعت محلی وجود ندارد.',
                'idempotency_key' => 'auto-recurring-dst-review-001',
            ])
            ->assertSessionHasErrors('due_date');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('personal-finance.recurring.occurrences.store', ['rule' => $ruleId]), [
                'due_date' => '2027-03-28',
                'action' => 'skipped',
                'note' => 'ساعت ۰۲:۳۰ به دلیل تغییر ساعت تابستانی وجود نداشت.',
                'idempotency_key' => 'auto-recurring-dst-skip-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('personal_finance_recurring_occurrences', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $ruleId,
            'due_date' => '2027-03-28',
            'due_time' => '02:30:00',
            'status' => 'skipped',
            'posting_status' => 'not_applicable',
            'ledger_entry_id' => null,
        ]);

        $this->assertSame(1, DB::table('personal_finance_recurring_occurrences')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('rule_id', $ruleId)
            ->where('due_date', '2027-03-28')
            ->count());

        $this->assertDatabaseHas('personal_finance_recurring_rules', [
            'id' => $ruleId,
            'next_due_date' => '2027-04-28',
        ]);

        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

}
