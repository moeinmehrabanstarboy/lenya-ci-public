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

    /**
     * @return array{User,int,int,int,int}
     */
    private function recurringFixture(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب قاعده‌های دوره‌ای',
            'type' => 'bank',
            'currency' => 'USD',
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه‌های دوره‌ای',
        );

        return [
            $owner,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $account->getKey(),
            (int) $category->getKey(),
        ];
    }

    private function createRecurringRule(
        User $owner,
        int $tenantId,
        int $workspaceId,
        int $accountId,
        int $categoryId,
        array $overrides,
    ): int {
        $payload = array_replace([
            'title' => 'قاعده تکرارشونده',
            'type' => 'expense',
            'amount' => '25.0000',
            'currency' => 'USD',
            'cadence' => 'monthly',
            'start_date' => '2027-01-31',
            'end_date' => null,
            'due_time' => '09:00',
            'timezone' => 'Europe/Berlin',
            'financial_account_id' => $accountId,
            'category_id' => $categoryId,
            'description' => 'یادآوری برای بررسی دستی',
            'idempotency_key' => 'recurring-rule-create-default-001',
        ], $overrides);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenantId])
            ->post(route('personal-finance.recurring.store'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $id = DB::table('personal_finance_recurring_rules')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('idempotency_key', $payload['idempotency_key'])
            ->value('id');

        $this->assertNotNull($id);

        return (int) $id;
    }

    private function reviewRecurringDate(User $owner, int $tenantId, int $ruleId, string $date, string $key): void
    {
        Carbon::setTestNow(Carbon::parse($date.' 12:00:00', 'Europe/Berlin'));

        // Keep the test subscription active when advancing the simulated clock
        // to the occurrence date (some tests start on the subscription's first day).
        DB::table('subscriptions')
            ->where('tenant_id', $tenantId)
            ->update(['starts_at' => now()->subDay()]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenantId])
            ->post(route('personal-finance.recurring.occurrences.store', ['rule' => $ruleId]), [
                'due_date' => $date,
                'action' => 'reviewed',
                'note' => 'موعد برای بررسی دستی ثبت شد.',
                'idempotency_key' => $key,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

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
            'due_time' => '09:00',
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
                'due_time' => '10:15',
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
            'due_time' => '10:15:00',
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

    public function test_monthly_recurrence_preserves_the_original_day_after_short_months(): void
    {
        Carbon::setTestNow('2027-01-31 12:00:00');
        [$owner, $tenantId, $workspaceId, $accountId, $categoryId] = $this->recurringFixture();
        $ruleId = $this->createRecurringRule(
            $owner,
            $tenantId,
            $workspaceId,
            $accountId,
            $categoryId,
            [
                'start_date' => '2027-01-31',
                'end_date' => '2027-04-30',
                'idempotency_key' => 'monthly-anchor-create-0001',
            ],
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenantId])
            ->get(route('personal-finance.recurring.preview', ['rule' => $ruleId]))
            ->assertOk()
            ->assertJsonPath('nextOccurrence', '2027-01-31')
            ->assertJsonPath('followingOccurrence', '2027-02-28')
            ->assertJsonPath('mode', 'reminder_only')
            ->assertJsonPath('automaticPaymentEnabled', false);

        $sequence = [
            ['2027-01-31', '2027-02-28', 'active'],
            ['2027-02-28', '2027-03-31', 'active'],
            ['2027-03-31', '2027-04-30', 'active'],
            ['2027-04-30', '2027-05-31', 'completed'],
        ];

        foreach ($sequence as $index => [$dueDate, $nextDate, $status]) {
            $this->reviewRecurringDate(
                $owner,
                $tenantId,
                $ruleId,
                $dueDate,
                'monthly-anchor-review-'.($index + 1).'-0001',
            );

            $this->assertDatabaseHas('personal_finance_recurring_rules', [
                'id' => $ruleId,
                'next_due_date' => $nextDate,
                'status' => $status,
            ]);
        }

        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->count());
    }

    public function test_yearly_recurrence_returns_to_february_29_after_non_leap_years(): void
    {
        Carbon::setTestNow('2028-02-29 12:00:00');
        [$owner, $tenantId, $workspaceId, $accountId, $categoryId] = $this->recurringFixture();
        $ruleId = $this->createRecurringRule(
            $owner,
            $tenantId,
            $workspaceId,
            $accountId,
            $categoryId,
            [
                'cadence' => 'yearly',
                'start_date' => '2028-02-29',
                'end_date' => '2032-02-29',
                'idempotency_key' => 'yearly-leap-create-0001',
            ],
        );

        $sequence = [
            ['2028-02-29', '2029-02-28'],
            ['2029-02-28', '2030-02-28'],
            ['2030-02-28', '2031-02-28'],
            ['2031-02-28', '2032-02-29'],
        ];

        foreach ($sequence as $index => [$dueDate, $nextDate]) {
            $this->reviewRecurringDate(
                $owner,
                $tenantId,
                $ruleId,
                $dueDate,
                'yearly-leap-review-'.($index + 1).'-0001',
            );

            $this->assertDatabaseHas('personal_finance_recurring_rules', [
                'id' => $ruleId,
                'next_due_date' => $nextDate,
                'status' => 'active',
            ]);
        }

        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->count());
    }

    public function test_weekly_recurrence_keeps_local_calendar_dates_across_berlin_spring_dst_transition(): void
    {
        Carbon::setTestNow('2027-03-21 12:00:00');
        [$owner, $tenantId, $workspaceId, $accountId, $categoryId] = $this->recurringFixture();
        $ruleId = $this->createRecurringRule(
            $owner,
            $tenantId,
            $workspaceId,
            $accountId,
            $categoryId,
            [
                'cadence' => 'weekly',
                'start_date' => '2027-03-21',
                'timezone' => 'Europe/Berlin',
                'idempotency_key' => 'weekly-dst-create-0001',
            ],
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenantId])
            ->get(route('personal-finance.recurring.preview', ['rule' => $ruleId]))
            ->assertOk()
            ->assertJsonPath('timezone', 'Europe/Berlin')
            ->assertJsonPath('nextOccurrence', '2027-03-21')
            ->assertJsonPath('followingOccurrence', '2027-03-28');

        $this->reviewRecurringDate(
            $owner,
            $tenantId,
            $ruleId,
            '2027-03-21',
            'weekly-dst-review-0001',
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenantId])
            ->get(route('personal-finance.recurring.preview', ['rule' => $ruleId]))
            ->assertOk()
            ->assertJsonPath('nextOccurrence', '2027-03-28')
            ->assertJsonPath('followingOccurrence', '2027-04-04');

        $this->assertSame(0, DB::table('ledger_entries')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->count());
    }

    public function test_recurring_notifications_are_recipient_scoped_and_can_only_be_marked_read_by_recipient(): void
    {
        Carbon::setTestNow('2027-01-31 12:00:00');

        [$owner, $tenantId, $workspaceId, $accountId, $categoryId] = $this->recurringFixture();
        $ruleId = $this->createRecurringRule(
            $owner,
            $tenantId,
            $workspaceId,
            $accountId,
            $categoryId,
            [
                'start_date' => '2027-01-31',
                'idempotency_key' => 'recurring-notice-rule-0001',
            ],
        );

        $this->reviewRecurringDate(
            $owner,
            $tenantId,
            $ruleId,
            '2027-01-31',
            'recurring-notice-review-0001',
        );

        $occurrenceId = (int) DB::table('personal_finance_recurring_occurrences')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('rule_id', $ruleId)
            ->where('due_date', '2027-01-31')
            ->value('id');

        $this->assertGreaterThan(0, $occurrenceId);
        $otherRecipient = User::factory()->create();
        $occurredAt = now();

        $ownerNotificationId = (int) DB::table('personal_finance_recurring_notifications')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'recipient_user_id' => $owner->getKey(),
            'rule_id' => $ruleId,
            'occurrence_id' => $occurrenceId,
            'event_key' => 'automatic_posting_needs_review',
            'title' => 'موعد نیازمند بررسی',
            'message' => 'ثبت مالی انجام نشد.',
            'idempotency_key' => 'recurring-owner-notice-0001',
            'occurred_at' => $occurredAt,
            'read_at' => null,
            'created_at' => $occurredAt,
        ]);

        $otherNotificationId = (int) DB::table('personal_finance_recurring_notifications')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'recipient_user_id' => $otherRecipient->getKey(),
            'rule_id' => $ruleId,
            'occurrence_id' => $occurrenceId,
            'event_key' => 'automatic_posting_retry_scheduled',
            'title' => 'تلاش مجدد',
            'message' => 'اعلان متعلق به گیرنده دیگری است.',
            'idempotency_key' => 'recurring-other-notice-0001',
            'occurred_at' => $occurredAt,
            'read_at' => null,
            'created_at' => $occurredAt,
        ]);

        $session = ['current_tenant_id' => $tenantId];

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('personal-finance.recurring.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/recurring/index')
                ->where('unreadNotificationCount', 1)
                ->has('notifications', 1)
                ->where('notifications.0.id', $ownerNotificationId)
                ->where('notifications.0.eventKey', 'automatic_posting_needs_review')
                ->where('notifications.0.readAt', null));

        $this->actingAs($owner)
            ->withSession($session)
            ->patch(route('personal-finance.recurring.notifications.read', [
                'notification' => $otherNotificationId,
            ]))
            ->assertNotFound();

        $this->assertDatabaseNull('personal_finance_recurring_notifications', [
            'id' => $otherNotificationId,
            'read_at' => null,
        ]);

        $this->actingAs($owner)
            ->withSession($session)
            ->patch(route('personal-finance.recurring.notifications.read', [
                'notification' => $ownerNotificationId,
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('personal_finance_recurring_notifications', [
            'id' => $ownerNotificationId,
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
        ]);
        $this->assertNotNull(DB::table('personal_finance_recurring_notifications')
            ->where('id', $ownerNotificationId)
            ->value('read_at'));

        $this->actingAs($owner)
            ->withSession($session)
            ->get(route('personal-finance.recurring.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('unreadNotificationCount', 0)
                ->has('notifications', 1)
                ->where('notifications.0.id', $ownerNotificationId)
                ->where('notifications.0.readAt', fn ($value) => $value !== null));
    }

}
